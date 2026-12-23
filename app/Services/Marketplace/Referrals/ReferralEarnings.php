<?php

namespace App\Services\Marketplace\Referrals;

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Lo que el vendedor ve en su panel: nivel del mes, ganancias y ventas.
 */
class ReferralEarnings
{
    public function __construct(private readonly ReferralLevels $levels) {}

    public function summary(OrgCompany $company, OrgCompanyPartner $partner): array
    {
        $volume = $this->levels->monthlyVolume($partner, now());
        $tiers = $this->levels->tiers($company, $partner);
        $current = $this->levels->tierFor($tiers, $volume);
        $next = $tiers->first(fn ($tier) => (float) $tier->min_sales_volume > $volume);

        return [
            'month' => [
                'volume' => $volume,
                'tier_uid' => $current?->uid,
                'next_tier_uid' => $next?->uid,
                'missing_for_next' => $next ? round((float) $next->min_sales_volume - $volume, 2) : null,
            ],
            'earnings' => $this->earnings($partner),
        ];
    }

    public function sales(OrgCompanyPartner $partner, int $perPage): LengthAwarePaginator
    {
        return $this->levels->salesOf($partner)->with('customer')->latest()->latest('id')->paginate($perPage);
    }

    /**
     * Nivel y ganancias de varios vendedores con una sola consulta de ventas, para el dashboard.
     *
     * @param  Collection<int, OrgCompanyPartner>  $partners
     */
    public function attachMonth(OrgCompany $company, Collection $partners): void
    {
        $totals = $this->selectTotals($this->levels->serviceSales($company->id)->whereIn('seller_id', $partners->pluck('user_id')))
            ->addSelect('seller_id')
            ->groupBy('seller_id')
            ->get()
            ->keyBy('seller_id');
        $tiers = [];

        foreach ($partners as $partner) {
            $row = $totals->get($partner->user_id);
            $volume = (float) ($row->volume ?? 0);
            $tiers[$partner->org_seller_type_id] ??= $this->levels->tiers($company, $partner);
            $tier = $this->levels->tierFor($tiers[$partner->org_seller_type_id], $volume);

            $partner->performance = [
                'month_volume' => $volume,
                'tier' => $tier ? ['name' => $tier->name, 'percentage' => (float) $tier->commission_percentage] : null,
                'earnings' => $this->format($row),
            ];
        }
    }

    private function earnings(OrgCompanyPartner $partner): array
    {
        return $this->format($this->selectTotals($this->levels->salesOf($partner))->first());
    }

    /**
     * projected: del mes en curso, puede subir. confirmed: de meses cerrados, se paga el día 15.
     * to_deduct: ya se pagó y el cliente recibió un reembolso; el equipo lo descuenta y después
     * marca esa venta como "no aplica" en el dashboard.
     */
    private function selectTotals(Builder $sales): QueryBuilder
    {
        $paidDate = ReferralLevels::paidDate();
        $month = now()->startOfMonth()->toDateTimeString();
        $sum = fn (string $condition, string $column = 'commission_amount') => "COALESCE(SUM(CASE WHEN {$condition} THEN {$column} END), 0)";

        return $sales->toBase()->selectRaw(
            "COUNT(CASE WHEN payment_status = 'paid' THEN 1 END) AS sales,"
            .$sum("payment_status = 'paid' AND {$paidDate} >= ?", 'total_amount').' AS volume,'
            .$sum("payment_status = 'paid' AND commission_status = 'pending' AND {$paidDate} >= ?").' AS projected,'
            .$sum("payment_status = 'paid' AND commission_status = 'pending' AND {$paidDate} < ?").' AS confirmed,'
            .$sum("commission_status = 'paid'").' AS paid,'
            .$sum("payment_status = 'refunded' AND commission_status = 'paid'").' AS to_deduct',
            [$month, $month, $month],
        );
    }

    /** Sin ventas, todo en cero. */
    private function format(?object $totals): array
    {
        return [
            'sales' => (int) ($totals->sales ?? 0),
            'projected' => (float) ($totals->projected ?? 0),
            'confirmed' => (float) ($totals->confirmed ?? 0),
            'paid' => (float) ($totals->paid ?? 0),
            'to_deduct' => (float) ($totals->to_deduct ?? 0),
        ];
    }
}
