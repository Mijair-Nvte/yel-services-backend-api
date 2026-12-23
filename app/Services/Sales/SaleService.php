<?php

namespace App\Services\Sales;

use App\Enums\SaleOrigin;
use App\Enums\SaleType;
use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgSale;
use App\Models\OrgService;
use App\Models\User;
use App\Services\Marketplace\Referrals\ReferralCommission;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sección "Ventas" del dashboard: todas las ventas, con o sin vendedor. */
class SaleService
{
    private const WITH = ['customer', 'seller:id,name,email', 'seller.partnerProfile.sellerType', 'service:id,name'];

    public function __construct(
        private readonly SaleFilters $filters,
        private readonly ReferralCommission $commission,
    ) {}

    public function list(OrgCompany $company, array $filters): LengthAwarePaginator
    {
        return $this->query($company, $filters)->paginate($filters['per_page'] ?? 20);
    }

    /** La misma consulta de la tabla: la usan también el Excel y el PDF. */
    public function query(OrgCompany $company, array $filters): Builder
    {
        return $this->filtered($company, $filters)->with(self::WITH)->latest()->latest('id');
    }

    /** Totales y servicios más vendidos, con los mismos filtros de la tabla. */
    public function summary(OrgCompany $company, array $filters): array
    {
        $totals = $this->filtered($company, $filters)->toBase()->selectRaw("
            COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total_amount END), 0) AS collected,
            COUNT(CASE WHEN payment_status = 'paid' THEN 1 END) AS collected_count,
            COALESCE(SUM(CASE WHEN payment_status = 'pending' THEN total_amount END), 0) AS to_collect,
            COUNT(CASE WHEN payment_status = 'pending' THEN 1 END) AS to_collect_count,
            COALESCE(SUM(CASE WHEN payment_status = 'refunded' THEN total_amount END), 0) AS refunded,
            COUNT(CASE WHEN payment_status = 'refunded' THEN 1 END) AS refunded_count
        ")->first();

        // Los cursos y algunos formularios no están ligados al catálogo: se agrupan por su nombre.
        $byName = 'CASE WHEN org_service_id IS NULL THEN product_name END';
        $top = $this->filtered($company, $filters)
            ->where('payment_status', 'paid')
            ->toBase()
            ->selectRaw('org_service_id, MAX(product_name) AS name, COUNT(*) AS sales, SUM(total_amount) AS total')
            ->groupBy('org_service_id', DB::raw($byName))
            ->orderByDesc('sales')->orderByDesc('total')
            ->limit(5)
            ->get();
        $names = OrgService::withTrashed()->whereIn('id', $top->pluck('org_service_id')->filter())->pluck('name', 'id');

        return [
            'collected' => (float) $totals->collected,
            'collected_count' => (int) $totals->collected_count,
            'average' => $totals->collected_count ? round($totals->collected / $totals->collected_count, 2) : 0.0,
            'to_collect' => (float) $totals->to_collect,
            'to_collect_count' => (int) $totals->to_collect_count,
            'refunded' => (float) $totals->refunded,
            'refunded_count' => (int) $totals->refunded_count,
            'top_services' => $top->map(fn (object $row) => [
                'name' => $names[$row->org_service_id] ?? $row->name ?? 'Sin nombre',
                'sales' => (int) $row->sales,
                'total' => (float) $row->total,
            ])->all(),
        ];
    }

    /** Opciones de los filtros y del selector de vendedor. */
    public function options(OrgCompany $company): array
    {
        $sellers = OrgCompanyPartner::with(['user:id,name,email', 'sellerType'])
            ->where('org_company_id', $company->id)
            ->get()
            ->filter(fn (OrgCompanyPartner $partner) => $partner->user !== null)
            ->map(fn (OrgCompanyPartner $partner) => [
                ...$partner->user->only(['id', 'name', 'email']),
                'type' => $partner->typeSlug(),
                'can_sell' => $partner->status === 'approved',
            ]);

        // Ventas antiguas de personas que no están en Vendedores: se pueden filtrar, no asignar.
        $others = User::whereIn('id', OrgSale::where('org_company_id', $company->id)->whereNotNull('seller_id')->select('seller_id'))
            ->whereNotIn('id', $sellers->pluck('id'))
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user) => [...$user->only(['id', 'name', 'email']), 'type' => null, 'can_sell' => false]);

        return [
            'sellers' => $sellers->toBase()->concat($others)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
            'services' => OrgService::where('org_company_id', $company->id)->orderBy('name')->toBase()->get(['id', 'name'])->all(),
            'types' => array_map(fn (SaleType $type) => ['value' => $type->value, 'label' => $type->label()], SaleType::cases()),
            'origins' => array_map(fn (SaleOrigin $origin) => ['value' => $origin->value, 'label' => $origin->label()], SaleOrigin::cases()),
        ];
    }

    /** Cómo quedaría la comisión con otro monto u otro vendedor, sin guardar nada. */
    public function preview(OrgCompany $company, OrgSale $sale, float $total, ?int $sellerId): OrgSale
    {
        return $sale->fill($this->commissionFor($company, $sale, $total, $sellerId));
    }

    public function update(OrgCompany $company, OrgSale $sale, array $data): OrgSale
    {
        return DB::transaction(function () use ($company, $sale, $data) {
            // Un aviso de Stripe puede cambiar la misma venta al mismo tiempo.
            $sale = OrgSale::with('customer')->lockForUpdate()->findOrFail($sale->id);
            $sellerId = $data['seller_id'] ?? null;
            $sellerChanged = $sellerId !== $sale->seller_id;
            $commission = $this->commissionFor($company, $sale, (float) $data['total_amount'], $sellerId);

            $sale->update([
                'product_name' => $data['product_name'],
                'total_amount' => $data['total_amount'],
                'seller_id' => $sellerId,
                ...$commission,
            ]);
            $this->updateCustomer($sale, $data);

            // La venta puede subir de nivel a su nuevo vendedor. Los meses cerrados no se tocan.
            if ($sellerChanged && $sale->commission_percentage && $sale->soldAt()->isCurrentMonth()) {
                $this->commission->raiseMonth($this->seller($company, $sellerId), (float) $sale->commission_percentage);
            }

            return $this->fresh($sale);
        });
    }

    public function fresh(OrgSale $sale): OrgSale
    {
        return OrgSale::with(self::WITH)->findOrFail($sale->id);
    }

    private function filtered(OrgCompany $company, array $filters): Builder
    {
        return $this->filters->sales($company, $filters)
            ->when($filters['from'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '>=', "{$date} 00:00:00"))
            ->when($filters['to'] ?? null, fn (Builder $query, string $date) => $query->where('created_at', '<=', "{$date} 23:59:59"))
            ->when($filters['service_id'] ?? null, fn (Builder $query, int $id) => $query->where('org_service_id', $id))
            ->when($filters['payment_status'] ?? null, fn (Builder $query, string $status) => $query->where('payment_status', $status))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => SaleType::from($type)->filter($query))
            ->when($filters['origin'] ?? null, fn (Builder $query, string $origin) => SaleOrigin::from($origin)->filter($query))
            ->when($filters['channel'] ?? null, fn (Builder $query, string $channel) => $channel === 'direct'
                ? $query->whereNull('seller_id')
                : $query->whereNotNull('seller_id'));
    }

    /**
     * Qué cambia en la comisión al editar el monto o el vendedor. Vacío si no cambia nada.
     *
     * - Otro vendedor: se calcula con su nivel del mes. Si no hay cómo calcularla, queda en $0 por definir.
     * - Otro monto: se conserva el porcentaje, salvo que el equipo haya escrito la comisión a mano.
     */
    private function commissionFor(OrgCompany $company, OrgSale $sale, float $total, ?int $sellerId): array
    {
        $oldTotal = (float) $sale->total_amount;
        $sellerChanged = $sellerId !== $sale->seller_id;
        if (! $sellerChanged && $total === $oldTotal) {
            return [];
        }
        if ($sale->commission_status === 'paid') {
            $this->fail($sellerChanged ? 'seller_id' : 'total_amount', 'La comisión de esta venta ya se pagó. Pásala a pendiente en Comisiones antes de cambiar el monto o el vendedor.');
        }

        if ($sellerChanged) {
            return $this->commissionOfNewSeller($company, $sale, $total, $sellerId);
        }

        $current = (float) $sale->commission_amount;
        $percentage = $sale->commission_percentage !== null ? (float) $sale->commission_percentage : null;
        $isManual = $sale->commission_is_manual
            || ($percentage !== null && $current !== round($oldTotal * $percentage / 100, 2));
        if ($sale->commission_status !== 'pending' || $isManual || $oldTotal <= 0) {
            return [];
        }

        return ['commission_amount' => round($total * ($percentage !== null ? $percentage / 100 : $current / $oldTotal), 2)];
    }

    private function commissionOfNewSeller(OrgCompany $company, OrgSale $sale, float $total, ?int $sellerId): array
    {
        $none = [
            'commission_percentage' => null, 'commission_amount' => 0, 'commission_status' => 'not_applicable',
            'commission_is_manual' => false, 'seller_payout_date' => null,
        ];
        if (! $sellerId) {
            return $none;
        }

        $partner = $this->seller($company, $sellerId);
        if ($sale->customer?->user_id === $sellerId) {
            $this->fail('seller_id', 'Esta persona es quien compró: no gana comisión por sus propias compras.');
        }
        if (in_array($sale->payment_status, ['failed', 'refunded'], true)) {
            return $none;
        }

        // Solo los servicios cobrados tienen porcentaje automático. Los cursos y formularios se definen en Comisiones.
        $isPaid = $sale->payment_status === 'paid';
        $percentage = $isPaid && $sale->org_service_id ? $this->commission->percentageFor($company, $partner, $sale, $total) : null;

        return [
            ...$none,
            'commission_percentage' => $percentage,
            'commission_amount' => round($total * ($percentage ?? 0) / 100, 2),
            'commission_status' => 'pending',
            'seller_payout_date' => $isPaid ? ReferralCommission::payoutDate($sale->soldAt()) : null,
        ];
    }

    private function seller(OrgCompany $company, int $userId): OrgCompanyPartner
    {
        return OrgCompanyPartner::with('sellerType')
            ->where('org_company_id', $company->id)
            ->where('user_id', $userId)
            ->where('status', 'approved')
            ->first() ?? $this->fail('seller_id', 'Esta persona no es un vendedor activo. Agrégala primero en Vendedores.');
    }

    /** Cambia la ficha del cliente, que comparten todas sus compras. El nombre solo se separa si cambió. */
    private function updateCustomer(OrgSale $sale, array $data): void
    {
        if (! $customer = $sale->customer) {
            return;
        }

        $name = trim($data['customer_name']);
        if ($name !== trim("{$customer->first_name} {$customer->last_name}")) {
            [$customer->first_name, $customer->last_name] = array_pad(explode(' ', $name, 2), 2, null);
        }
        $customer->fill(['email' => $data['customer_email'] ?? null, 'phone' => $data['customer_phone'] ?? null])->save();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
