<?php

namespace App\Http\Controllers\Api\Marketplace\Referrals;

use App\Http\Controllers\Controller;
use App\Http\Resources\Marketplace\Referrals\ReferralSaleResource;
use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Services\Marketplace\Referrals\ReferralEarnings;
use App\Services\Marketplace\Referrals\ReferralLevels;
use App\Services\Marketplace\Referrals\ReferralProgram;
use Illuminate\Http\Request;

/**
 * "Gana refiriendo" del portal.
 */
class ReferralController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(
        private readonly ReferralProgram $program,
        private readonly ReferralLevels $levels,
        private readonly ReferralEarnings $earnings,
    ) {}

    /** Niveles para la invitación y, si ya participa, su código. */
    public function show(string $companyUid, Request $request)
    {
        $company = $this->company($companyUid);

        return $this->program($company, $this->program->partnerOf($company, $request->user()));
    }

    public function join(string $companyUid, Request $request)
    {
        $request->validate(['terms' => ['accepted']], ['terms.accepted' => 'Acepta las políticas para unirte.']);
        $company = $this->company($companyUid);

        return $this->program($company, $this->program->join($company, $request->user()));
    }

    public function summary(string $companyUid, Request $request)
    {
        $company = $this->company($companyUid);

        return response()->json(['data' => $this->earnings->summary($company, $this->member($company, $request))]);
    }

    public function sales(string $companyUid, Request $request)
    {
        $member = $this->member($this->company($companyUid), $request);

        return ReferralSaleResource::collection($this->earnings->sales($member, self::PER_PAGE));
    }

    private function program(OrgCompany $company, ?OrgCompanyPartner $partner)
    {
        $isMember = $this->program->isMember($partner);
        $tiers = $this->levels->tiers($company, $partner);
        $current = $isMember ? $this->levels->tierFor($tiers, $this->levels->monthlyVolume($partner, now())) : null;

        return response()->json(['data' => [
            'status' => match (true) {
                $isMember => 'member',
                in_array($partner?->status, ['rejected', 'suspended'], true) => 'suspended',
                default => 'guest',
            },
            'referral_code' => $isMember ? $partner->referral_code : null,
            // Lo que gana hoy por cada venta, para mostrarlo en los servicios.
            'percentage' => $current ? (float) $current->commission_percentage : null,
            'payout_day' => config('marketplace.referrals.payout_day'),
            'tiers' => $tiers->map(fn ($tier) => [
                'uid' => $tier->uid,
                'name' => $tier->name,
                'min_volume' => (float) $tier->min_sales_volume,
                'percentage' => (float) $tier->commission_percentage,
            ]),
        ]]);
    }

    private function member(OrgCompany $company, Request $request): OrgCompanyPartner
    {
        $partner = $this->program->partnerOf($company, $request->user());
        abort_unless($this->program->isMember($partner), 403, 'Únete a Gana refiriendo para ver tus ganancias.');

        return $partner;
    }

    private function company(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }
}
