<?php

namespace App\Services\Marketplace\Referrals;

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\User;
use App\Services\Partner\PartnerService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Quién participa en "Gana refiriendo" y de quién es cada código.
 *
 * Desde la tienda la gente se une al instante y siempre como vendedor externo.
 * Los internos se asignan en el dashboard y entran sin aceptar nada más.
 */
class ReferralProgram
{
    public const SOURCE = 'marketplace';

    public function __construct(private readonly PartnerService $partners) {}

    public function partnerOf(OrgCompany $company, User $user): ?OrgCompanyPartner
    {
        return OrgCompanyPartner::with('sellerType')
            ->where('org_company_id', $company->id)
            ->where('user_id', $user->id)
            ->first();
    }

    /** Tener código no basta: YEL Pro e Investor lo dan al registrarse, sin estas políticas. */
    public function isMember(?OrgCompanyPartner $partner): bool
    {
        return $partner?->status === 'approved'
            && ($partner->terms_accepted_at !== null || $partner->sellerType?->slug === 'internal');
    }

    /** Se puede repetir sin cambiar el código ni el tipo de vendedor. */
    public function join(OrgCompany $company, User $user): OrgCompanyPartner
    {
        $existing = $this->partnerOf($company, $user);

        if (in_array($existing?->status, ['rejected', 'suspended'], true)) {
            throw ValidationException::withMessages([
                'terms' => 'Tu participación está suspendida. Escríbenos para revisarla.',
            ]);
        }

        try {
            $partner = $this->partners->joinProgram($user, $company);
        } catch (UniqueConstraintViolationException) {
            // Dos clics a la vez: el otro ya la creó.
            $partner = $this->partnerOf($company, $user);
        }

        $partner->update([
            'source' => $existing ? $partner->source : self::SOURCE,
            'terms_accepted_at' => now(),
            'terms_version' => config('marketplace.referrals.terms_version'),
        ]);

        return $partner->load('sellerType');
    }

    /** Vendedor que gana con este código. Nadie gana por comprar con el suyo. */
    public function partnerByCode(OrgCompany $company, ?string $code, ?int $buyerId): ?OrgCompanyPartner
    {
        if (blank($code)) {
            return null;
        }

        return OrgCompanyPartner::where('org_company_id', $company->id)
            ->where('referral_code', $code)
            ->where('status', 'approved')
            ->when($buyerId, fn ($query) => $query->where('user_id', '!=', $buyerId))
            ->first();
    }
}
