<?php

namespace App\Services\Partner;

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgCompanyUser;
use App\Models\OrgPartnerTier;
use App\Models\OrgSellerType;
use App\Models\User;
use App\Services\Marketplace\Referrals\ReferralEarnings;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Gestión de vendedores" del dashboard: quién vende, de qué tipo es y si puede ganar.
 *
 * Los externos se unen solos desde la tienda. Los internos solo se asignan aquí.
 */
class SellerManagementService
{
    /** Estados en los que el código del vendedor no gana comisión hasta reactivarlo. */
    private const BLOCKED = ['rejected', 'suspended'];

    public function __construct(
        private readonly PartnerService $partners,
        private readonly ReferralEarnings $earnings,
    ) {}

    /** @param  array{type?: ?string, status?: ?string, search?: ?string, per_page?: ?int}  $filters */
    public function list(OrgCompany $company, array $filters): LengthAwarePaginator
    {
        $sellers = $this->sellers($company)
            ->with(['user:id,name,email', 'sellerType'])
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $this->ofType($query, $type))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query
                    ->where('referral_code', 'like', "%{$search}%")
                    ->orWhereHas('user', fn (Builder $user) => $user
                        ->where(fn (Builder $user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))
            ))
            ->latest()->latest('id')
            ->paginate($filters['per_page'] ?? 20);

        $this->earnings->attachMonth($company, $sellers->getCollection());

        return $sellers;
    }

    /** Cuántos hay en cada pestaña de la pantalla. */
    public function counts(OrgCompany $company): array
    {
        return [
            'all' => $this->sellers($company)->count(),
            'internal' => $this->ofType($this->sellers($company), OrgSellerType::INTERNAL)->count(),
            'external' => $this->ofType($this->sellers($company), OrgSellerType::EXTERNAL)->count(),
            'suspended' => $this->sellers($company)->where('status', 'suspended')->count(),
            'pending' => $this->sellers($company)->where('status', 'pending')->count(),
        ];
    }

    /** @return Collection<int, array> Usuarios de la empresa, con el tipo de vendedor que ya tengan. */
    public function candidates(OrgCompany $company): Collection
    {
        $sellers = $this->sellers($company)->with('sellerType')->get()->keyBy('user_id');

        return OrgCompanyUser::with('user:id,name,email')
            ->where('org_company_id', $company->id)
            ->where('is_active', true)
            ->get()
            ->filter(fn (OrgCompanyUser $member) => $member->user !== null)
            ->map(fn (OrgCompanyUser $member) => [
                'user' => $member->user->only(['id', 'name', 'email']),
                'seller' => ($seller = $sellers->get($member->user_id))
                    ? ['type' => $seller->typeSlug(), 'status' => $seller->status]
                    : null,
            ])
            ->sortBy('user.name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /** Si la persona ya vendía como externa, conserva su código y sus ventas. */
    public function assignInternal(OrgCompany $company, User $user): OrgCompanyPartner
    {
        $existing = $this->sellers($company)->where('user_id', $user->id)->first();

        if ($existing) {
            if (in_array($existing->status, self::BLOCKED, true)) {
                $this->fail('seller_type', 'Esta persona está suspendida como vendedor. Reactívala antes de cambiar su tipo.');
            }

            return DB::transaction(fn () => $this->approve($this->changeType($existing, OrgSellerType::INTERNAL)));
        }

        $isMember = OrgCompanyUser::where('org_company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists();
        if (! $isMember) {
            $this->fail('user_id', 'Esta persona no pertenece a la empresa. Invítala antes de asignarla.');
        }

        $type = $this->type($company->id, OrgSellerType::INTERNAL);

        return $this->partners->joinProgram($user, $company, [
            'seller_type_id' => $type->id,
            'partner_tier_id' => $this->tierId($company->id, $type->id, 0),
        ]);
    }

    /**
     * Las ventas nuevas usan los porcentajes del tipo nuevo; las anteriores conservan los suyos
     * (ver ReferralCommission). El código no cambia.
     */
    public function changeType(OrgCompanyPartner $seller, string $slug): OrgCompanyPartner
    {
        return DB::transaction(function () use ($seller, $slug) {
            $seller = $this->lock($seller);
            if ($seller->typeSlug() === $slug) {
                return $seller;
            }

            $type = $this->type($seller->org_company_id, $slug);
            $seller->update([
                'org_seller_type_id' => $type->id,
                // Nivel que usa YEL Pro, según el volumen de siempre.
                'org_partner_tier_id' => $this->tierId($seller->org_company_id, $type->id, (float) $seller->lifetime_sales_volume),
                'seller_type_changed_at' => now(),
            ]);

            return $seller->load('sellerType');
        });
    }

    /** Su código deja de ganar en ventas nuevas. Lo ya ganado se conserva. */
    public function suspend(OrgCompanyPartner $seller): OrgCompanyPartner
    {
        return DB::transaction(function () use ($seller) {
            $seller = $this->lock($seller);
            if (! in_array($seller->status, ['approved', 'suspended'], true)) {
                $this->fail('status', 'Solo se puede suspender a un vendedor activo.');
            }
            $seller->update(['status' => 'suspended']);

            return $seller;
        });
    }

    /** Aprueba una solicitud o reactiva a un vendedor, con el mismo código de siempre. */
    public function approve(OrgCompanyPartner $seller): OrgCompanyPartner
    {
        return DB::transaction(function () use ($seller) {
            $seller = $this->lock($seller);

            return $seller->status === 'approved' ? $seller : $this->partners->approvePartner($seller);
        });
    }

    public function reject(OrgCompanyPartner $seller): OrgCompanyPartner
    {
        return DB::transaction(function () use ($seller) {
            $seller = $this->lock($seller);
            if (! in_array($seller->status, ['pending', 'reviewing', 'rejected'], true)) {
                $this->fail('status', 'Solo se puede rechazar una solicitud pendiente. Para detener a un vendedor activo, suspéndelo.');
            }

            return $this->partners->rejectPartner($seller);
        });
    }

    private function sellers(OrgCompany $company): Builder
    {
        return OrgCompanyPartner::where('org_company_id', $company->id);
    }

    /** Sin tipo asignado se trata como externo, igual que al calcular comisiones. */
    private function ofType(Builder $query, string $slug): Builder
    {
        $isInternal = fn (Builder $type) => $type->where('slug', OrgSellerType::INTERNAL);

        return $slug === OrgSellerType::INTERNAL
            ? $query->whereHas('sellerType', $isInternal)
            : $query->whereDoesntHave('sellerType', $isInternal);
    }

    /** Dos personas del equipo pueden cambiar al mismo vendedor a la vez. */
    private function lock(OrgCompanyPartner $seller): OrgCompanyPartner
    {
        return OrgCompanyPartner::with(['user', 'sellerType'])->lockForUpdate()->findOrFail($seller->id);
    }

    private function type(int $companyId, string $slug): OrgSellerType
    {
        return OrgSellerType::where('org_company_id', $companyId)->where('slug', $slug)->first()
            ?? $this->fail('seller_type', 'La empresa no tiene configurado este tipo de vendedor.');
    }

    private function tierId(int $companyId, int $typeId, float $volume): ?int
    {
        return OrgPartnerTier::where('org_company_id', $companyId)
            ->where('org_seller_type_id', $typeId)
            ->where('is_active', true)
            ->where('min_sales_volume', '<=', $volume)
            ->orderByDesc('min_sales_volume')
            ->value('id');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
