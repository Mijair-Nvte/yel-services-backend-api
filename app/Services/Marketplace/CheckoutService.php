<?php

namespace App\Services\Marketplace;

use App\Models\OrgCompany;
use App\Models\OrgService;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Revisa el carrito y abre el pago en Stripe. Aquí no se guarda nada:
 * la venta se registra cuando Stripe confirma (ver PurchaseService).
 */
class CheckoutService
{
    /** Mínimo que Stripe acepta cobrar en dólares. */
    private const MIN_PRICE = 0.50;

    public function __construct(private readonly StripeCheckout $stripe) {}

    /** Devuelve la dirección de la página de pago. */
    public function start(OrgCompany $company, User $user, string $state, array $serviceUids, ?string $referralCode = null): string
    {
        $services = $this->purchasable($company, $state, $serviceUids);

        return $this->stripe->open($company, $user, $state, $services, $referralCode)->url;
    }

    /** @return Collection<int, OrgService> */
    private function purchasable(OrgCompany $company, string $state, array $uids): Collection
    {
        $services = OrgService::where('org_company_id', $company->id)
            ->where('is_active', true)
            ->whereIn('uid', $uids)
            ->get();

        $problems = $services
            ->map(fn (OrgService $service) => match (true) {
                ! $service->isAvailableIn($state) => "“{$service->name}” no está disponible en tu estado.",
                $service->price < self::MIN_PRICE => "“{$service->name}” todavía no tiene un precio confirmado.",
                default => null,
            })
            ->filter()
            ->values();

        if ($services->count() < count($uids)) {
            $problems->push('Uno de los servicios de tu carrito ya no está disponible.');
        }

        if ($problems->isNotEmpty()) {
            throw ValidationException::withMessages(['service_uids' => $problems->all()]);
        }

        return $services;
    }
}
