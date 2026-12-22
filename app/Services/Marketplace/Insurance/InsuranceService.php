<?php

namespace App\Services\Marketplace\Insurance;

use App\Models\OrgCompany;
use App\Models\OrgCustomer;
use App\Models\OrgInsuranceApplication;
use App\Models\User;
use App\Traits\HandlesCustomers;
use App\Traits\TriggersModuleAutomations;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Crea y consulta las solicitudes de seguro de una persona.
 * El equipo las administra desde el dashboard, junto con las de YEL Pro e Investor.
 */
class InsuranceService
{
    use HandlesCustomers, TriggersModuleAutomations;

    /** Nombre del módulo en los ajustes del dashboard (avisos por correo y GoHighLevel). */
    private const MODULE = 'insurances';

    public function paginate(OrgCompany $company, User $user, ?string $purpose, int $perPage): LengthAwarePaginator
    {
        return $this->applicationsOf($company, $user)
            ->when($purpose, fn (Builder $query) => $query->where('purpose', $purpose))
            ->latest()->latest('id')
            ->paginate($perPage);
    }

    public function findOrFail(OrgCompany $company, User $user, string $uid): OrgInsuranceApplication
    {
        return $this->applicationsOf($company, $user)->where('uid', $uid)->firstOrFail();
    }

    /** Avance y ganancias de todas las personas que ha referido. */
    public function referralSummary(OrgCompany $company, User $user): array
    {
        $totals = $this->applicationsOf($company, $user)
            ->where('purpose', OrgInsuranceApplication::PURPOSE_REFERRAL)
            ->toBase()
            ->selectRaw("
                COUNT(*) AS total,
                COUNT(CASE WHEN status = 'Open' THEN 1 END) AS in_progress,
                COUNT(CASE WHEN status = 'Won' THEN 1 END) AS approved,
                COUNT(CASE WHEN status IN ('Lost', 'Abandon') THEN 1 END) AS closed,
                COALESCE(SUM(CASE WHEN commission_status = 'pending' THEN commission_amount END), 0) AS commission_pending,
                COALESCE(SUM(CASE WHEN commission_status = 'paid' THEN commission_amount END), 0) AS commission_paid
            ")
            ->first();

        return [
            'total' => (int) $totals->total,
            'in_progress' => (int) $totals->in_progress,
            'approved' => (int) $totals->approved,
            'closed' => (int) $totals->closed,
            'commission_pending' => (float) $totals->commission_pending,
            'commission_paid' => (float) $totals->commission_paid,
        ];
    }

    /** @param  array<string, string|null>  $data  Datos validados por InsuranceRequest. */
    public function submit(OrgCompany $company, User $user, array $data): OrgInsuranceApplication
    {
        if ($this->isForSelf($user, $data)) {
            $data['purpose'] = OrgInsuranceApplication::PURPOSE_SELF;
            $data['applicant_email'] = $user->email;
        }

        $application = DB::transaction(fn () => OrgInsuranceApplication::create([
            ...Arr::except($data, 'consent'),
            'applicant_consent_at' => isset($data['consent']) ? now() : null,
            'org_company_id' => $company->id,
            'user_id' => $user->id,
            'org_customer_id' => $this->customerId($company, $user, $data),
            'source' => OrgInsuranceApplication::SOURCE_MARKETPLACE,
            'status' => 'Open',
        ]));

        $this->triggerAutomations($company, self::MODULE, 'created', $application->load(['customer', 'user']));

        return $application;
    }

    private function applicationsOf(OrgCompany $company, User $user): Builder
    {
        return OrgInsuranceApplication::query()
            ->where('org_company_id', $company->id)
            ->where('user_id', $user->id);
    }

    /** Referirse a uno mismo cuenta como solicitud propia, así que no gana comisión. */
    private function isForSelf(User $user, array $data): bool
    {
        $digits = fn (?string $phone) => substr(preg_replace('/\D/', '', (string) $phone), -10);
        $ownPhone = $digits($user->profile?->phone);

        return $data['purpose'] === OrgInsuranceApplication::PURPOSE_SELF
            || strcasecmp($data['applicant_email'], $user->email) === 0
            || ($ownPhone !== '' && $ownPhone === $digits($data['applicant_phone']));
    }

    private function customerId(OrgCompany $company, User $user, array $data): int
    {
        $own = $data['purpose'] === OrgInsuranceApplication::PURPOSE_SELF
            ? OrgCustomer::where('org_company_id', $company->id)->where('user_id', $user->id)->value('id')
            : null;

        return $own ?? $this->findOrCreateCustomer(
            $company->id, $data['applicant_name'], $data['applicant_email'], $data['applicant_phone']
        );
    }
}
