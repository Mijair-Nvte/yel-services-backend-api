<?php

namespace App\Services\Marketplace\Referrals;

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgPartnerTier;
use App\Models\OrgSale;
use App\Models\OrgSellerType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Niveles del programa. Los rangos y porcentajes se cambian en org_partner_tiers.
 *
 * El nivel depende de las ventas de servicios pagadas en el mes, sumando la tienda y YEL Pro.
 * No usa `org_partner_tier_id` ni `lifetime_sales_volume`: guardan el acumulado de siempre, de YEL Pro.
 */
class ReferralLevels
{
    /** @return Collection<int, OrgPartnerTier> De menor a mayor. Sin vendedor, los de externos. */
    public function tiers(OrgCompany $company, ?OrgCompanyPartner $partner = null): Collection
    {
        $sellerTypeId = $partner?->org_seller_type_id
            ?? OrgSellerType::where('org_company_id', $company->id)->where('slug', 'external')->value('id');

        return OrgPartnerTier::where('org_company_id', $company->id)
            ->where('org_seller_type_id', $sellerTypeId)
            ->where('is_active', true)
            ->orderBy('min_sales_volume')
            ->get();
    }

    /** @param  Collection<int, OrgPartnerTier>  $tiers */
    public function tierFor(Collection $tiers, float $volume): ?OrgPartnerTier
    {
        return $tiers->last(fn (OrgPartnerTier $tier) => (float) $tier->min_sales_volume <= $volume);
    }

    public function monthlyVolume(OrgCompanyPartner $partner, CarbonInterface $date): float
    {
        return (float) $this->paidSalesOfMonth($partner, $date)->sum('total_amount');
    }

    public function paidSalesOfMonth(OrgCompanyPartner $partner, CarbonInterface $date): Builder
    {
        return $this->salesOf($partner)
            ->where('payment_status', 'paid')
            ->whereBetween(DB::raw(self::paidDate()), [
                $date->copy()->startOfMonth()->toDateTimeString(),
                $date->copy()->endOfMonth()->toDateTimeString(),
            ]);
    }

    public function salesOf(OrgCompanyPartner $partner): Builder
    {
        return $this->serviceSales($partner->org_company_id)->where('seller_id', $partner->user_id);
    }

    /** Solo servicios: los cursos y los referidos de Investor no tienen `org_service_id`. */
    public function serviceSales(int $companyId): Builder
    {
        return OrgSale::where('org_company_id', $companyId)->whereNotNull('org_service_id');
    }

    /** YEL Pro no guarda `paid_at`: registra la venta al momento de cobrarla. */
    public static function paidDate(): string
    {
        return 'COALESCE(paid_at, created_at)';
    }
}
