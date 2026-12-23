<?php

namespace App\Services\Reporting;

use App\Models\OrgCompany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Personas que crearon su cuenta, por plataforma.
 * No incluye contactos del CRM, usuarios importados ni alumnos de Créalo.
 */
class RegistrationReportService
{
    private const PLATFORMS = ['services', 'pro', 'investor', 'unassigned'];

    private const MAX_USERS = 200;

    public function forPeriod(OrgCompany $company, Carbon $start, Carbon $end): array
    {
        $users = $this->registrations($company, $start, $end);

        return [
            'label' => $start->format('d M, Y').' - '.$end->format('d M, Y'),
            'kpis' => ['total' => $users->count()] + $this->countByPlatform($users),
            'trendChart' => $this->trend($users, $start, $end),
            // Los más recientes; los totales sí cuentan a todos
            'users' => $users->take(self::MAX_USERS)->map(fn ($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'platform' => $user->platform,
                'registered_at' => Carbon::parse($user->created_at)->format('d/m/Y h:i A'),
            ])->values(),
        ];
    }

    private function registrations(OrgCompany $company, Carbon $start, Carbon $end): Collection
    {
        $isStaff = DB::table('model_has_roles as mr')
            ->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->whereColumn('mr.model_id', 'u.id')
            ->where('mr.model_type', \App\Models\User::class)
            ->where('mr.org_company_id', $company->id)
            ->whereIn('r.name', ['admin', 'member']);

        $hasProperties = DB::table('org_properties')
            ->whereColumn('user_id', 'u.id')
            ->where('org_company_id', $company->id)
            ->whereNull('deleted_at');

        $hasReferralCode = DB::table('org_company_partners')
            ->whereColumn('user_id', 'u.id')
            ->where('org_company_id', $company->id)
            ->whereNotNull('referral_code')
            // Quien se unió desde la tienda no es un registro de YEL Pro
            ->whereNull('source');

        $belongsToCompany = DB::table('org_company_users')
            ->whereColumn('user_id', 'u.id')
            ->where('org_company_id', $company->id);

        return DB::table('users as u')
            ->select('u.id', 'u.name', 'u.email', 'u.created_at')
            ->selectRaw('u.id = ? as is_owner', [$company->owner_id])
            ->selectSub($isStaff->selectRaw('count(*)'), 'is_staff')
            ->selectSub((clone $hasProperties)->selectRaw('count(*)'), 'has_properties')
            ->selectSub((clone $hasReferralCode)->selectRaw('count(*)'), 'has_referral_code')
            ->whereNull('u.imported_from')
            ->whereBetween('u.created_at', [$start, $end])
            // Solo gente de esta empresa: nunca se muestran usuarios de otra
            ->where(fn ($query) => $query
                ->where('u.id', $company->owner_id)
                ->orWhereExists($belongsToCompany)
                ->orWhereExists($hasReferralCode)
                ->orWhereExists($hasProperties))
            ->orderByDesc('u.created_at')
            ->get()
            ->each(fn ($user) => $user->platform = $this->platform($user));
    }

    /** Cada persona cuenta una sola vez. */
    private function platform(object $user): string
    {
        return match (true) {
            $user->is_owner || $user->is_staff => 'services',
            // Un inversionista también recibe código de referido: se revisa antes que YEL Pro
            (bool) $user->has_properties => 'investor',
            (bool) $user->has_referral_code => 'pro',
            default => 'unassigned',
        };
    }

    private function countByPlatform(Collection $users): array
    {
        return array_replace(array_fill_keys(self::PLATFORMS, 0), $users->countBy('platform')->all());
    }

    /** Por día, o por mes si el rango pasa de 60 días. Incluye los días sin registros. */
    private function trend(Collection $users, Carbon $start, Carbon $end): array
    {
        $byMonth = $start->diffInDays($end) > 60;
        $format = $byMonth ? 'Y-m' : 'Y-m-d';
        $groups = $users->groupBy(fn ($user) => Carbon::parse($user->created_at)->format($format));

        $trend = [];
        $date = $byMonth ? $start->copy()->startOfMonth() : $start->copy();
        while ($date <= $end) {
            $name = $date->format($format);
            $trend[] = ['name' => $name] + $this->countByPlatform($groups->get($name, collect()));
            $byMonth ? $date->addMonth() : $date->addDay();
        }

        return $trend;
    }
}
