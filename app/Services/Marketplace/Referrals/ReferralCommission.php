<?php

namespace App\Services\Marketplace\Referrals;

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgSale;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Comisión de las ventas de la tienda, según la guía de comisiones:
 *
 * - Nace cuando el cliente paga, con el porcentaje del nivel del mes.
 * - Al subir de nivel, ese porcentaje se aplica a todas las ventas del mes. Nunca baja.
 * - Si el vendedor cambió entre interno y externo, sus ventas anteriores no se recalculan.
 * - Se paga el día 15 del mes siguiente al cobro. El equipo puede mover la fecha en Comisiones.
 * - Un reembolso la retira. Si ya se había pagado, queda por descontar (ver ReferralEarnings).
 *
 * Solo toca ventas con `commission_percentage`: las de YEL Pro no lo tienen y no se recalculan.
 */
class ReferralCommission
{
    public function __construct(private readonly ReferralLevels $levels) {}

    /**
     * Se llama una sola vez, con las ventas recién pagadas de una misma compra.
     *
     * @param  Collection<int, OrgSale>  $sales
     */
    public function earn(OrgCompany $company, Collection $sales): void
    {
        $sellerId = $sales->first()?->seller_id;
        $partner = $sellerId ? OrgCompanyPartner::where('org_company_id', $company->id)
            ->where('user_id', $sellerId)
            ->where('status', 'approved')
            ->first() : null;

        if (! $partner) {
            return;
        }

        $volume = $this->levels->monthlyVolume($partner, now());
        $tier = $this->levels->tierFor($this->levels->tiers($company, $partner), $volume);
        if (! $tier) {
            report(new \RuntimeException("El vendedor {$partner->id} no tiene un nivel configurado: sus ventas quedaron sin comisión."));

            return;
        }

        $percentage = (float) $tier->commission_percentage;
        // Si el equipo ya escribió la comisión mientras el banco confirmaba el pago, se respeta.
        $sales->reject(fn (OrgSale $sale) => $sale->commission_is_manual)
            ->each(fn (OrgSale $sale) => $this->apply($sale, $percentage));
        $this->raiseMonth($partner, $percentage);
    }

    /** Fecha programada de pago para una venta cobrada en `$paidAt`. */
    public static function payoutDate(CarbonInterface $paidAt): CarbonInterface
    {
        return $paidAt->copy()->startOfMonth()->addMonth()->setDay((int) config('marketplace.referrals.payout_day'));
    }

    /** Porcentaje que daría esta venta a un vendedor, contando lo que vendió ese mes. */
    public function percentageFor(OrgCompany $company, OrgCompanyPartner $partner, OrgSale $sale, float $total): ?float
    {
        $volume = $total + (float) $this->levels->paidSalesOfMonth($partner, $sale->soldAt())
            ->whereKeyNot($sale->id)
            ->sum('total_amount');
        $tier = $this->levels->tierFor($this->levels->tiers($company, $partner), $volume);

        return $tier ? (float) $tier->commission_percentage : null;
    }

    /** Solo se retira lo que falta por pagar; lo ya pagado se conserva para poder descontarlo. */
    public function reverse(OrgSale $sale): void
    {
        if ($sale->seller_id && $sale->commission_status === 'pending') {
            $sale->update(['commission_status' => 'not_applicable', 'commission_amount' => 0, 'seller_payout_date' => null]);
        }
    }

    /** Aplica el porcentaje a las ventas del mes en curso que tengan uno menor. */
    public function raiseMonth(OrgCompanyPartner $partner, float $percentage): void
    {
        $this->levels->paidSalesOfMonth($partner, now())
            ->where('commission_status', 'pending')
            ->where('commission_is_manual', false)
            ->where('commission_percentage', '<', $percentage)
            ->when($partner->seller_type_changed_at, fn ($query, $date) => $query
                ->where(DB::raw(ReferralLevels::paidDate()), '>=', $date->toDateTimeString()))
            ->get()
            // Montos escritos por el equipo antes de que existiera `commission_is_manual`.
            ->filter(fn (OrgSale $sale) => (float) $sale->commission_amount === $this->amount($sale, (float) $sale->commission_percentage))
            ->each(fn (OrgSale $sale) => $this->apply($sale, $percentage));
    }

    private function apply(OrgSale $sale, float $percentage): void
    {
        $sale->update([
            'commission_percentage' => $percentage,
            'commission_amount' => $this->amount($sale, $percentage),
            'commission_status' => 'pending',
            // Si el equipo ya movió la fecha, se respeta.
            'seller_payout_date' => $sale->seller_payout_date ?? self::payoutDate($sale->soldAt()),
        ]);
    }

    private function amount(OrgSale $sale, float $percentage): float
    {
        return round((float) $sale->total_amount * $percentage / 100, 2);
    }
}
