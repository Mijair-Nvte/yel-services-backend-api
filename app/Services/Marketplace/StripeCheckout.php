<?php

namespace App\Services\Marketplace;

use App\Models\OrgCompany;
use App\Models\OrgService;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Cashier\Cashier;
use Stripe\Checkout\Session;

/**
 * Única clase de la tienda que habla con la API de Stripe.
 */
class StripeCheckout
{
    /** Identifica en el webhook los pagos que vienen de la tienda. */
    public const PURCHASE_TYPE = 'marketplace_purchase';

    private const ITEM_PREFIX = 'item_';

    /** @param  Collection<int, OrgService>  $services */
    public function open(OrgCompany $company, User $user, string $state, Collection $services, ?string $referralCode = null): Session
    {
        $storeUrl = rtrim(config('app.marketplace_url'), '/');

        return Cashier::stripe()->checkout->sessions->create([
            'mode' => Session::MODE_PAYMENT,
            'locale' => 'es-419',
            'customer_email' => $user->email,
            'phone_number_collection' => ['enabled' => true],
            // El precio sale de la base de datos: los servicios no necesitan un Price ID en Stripe.
            'line_items' => $services->map(fn (OrgService $service) => [
                'quantity' => 1,
                'price_data' => [
                    'currency' => config('cashier.currency'),
                    'unit_amount' => (int) round($service->price * 100),
                    'product_data' => ['name' => $service->name],
                ],
            ])->values()->all(),
            'metadata' => $this->metadata($company, $user, $state, $services, $referralCode),
            'success_url' => "{$storeUrl}/checkout/success?session_id={CHECKOUT_SESSION_ID}",
            'cancel_url' => "{$storeUrl}/cart?checkout=cancelled",
        ]);
    }

    public function find(string $sessionId): array
    {
        return Cashier::stripe()->checkout->sessions->retrieve($sessionId)->toArray();
    }

    /**
     * Lo que se necesita para registrar la venta cuando Stripe confirme el pago.
     * Guarda el nombre y el precio del momento, por si cambian mientras la persona paga.
     */
    public function metadata(OrgCompany $company, User $user, string $state, Collection $services, ?string $referralCode = null): array
    {
        return [
            'type' => self::PURCHASE_TYPE,
            'company_uid' => $company->uid,
            'user_id' => $user->id,
            'customer_state' => $state,
            ...($referralCode ? ['referral_code' => $referralCode] : []),
            ...$services->mapWithKeys(fn (OrgService $service) => [
                self::ITEM_PREFIX.$service->uid => "{$service->price}|{$service->name}",
            ]),
        ];
    }

    /** @return Collection<string, array{name: string, price: string}> Por uid del servicio */
    public function items(array $session): Collection
    {
        return collect($session['metadata'])
            ->filter(fn (string $value, string $key) => str_starts_with($key, self::ITEM_PREFIX))
            ->mapWithKeys(function (string $value, string $key) {
                [$price, $name] = explode('|', $value, 2);

                return [substr($key, strlen(self::ITEM_PREFIX)) => ['name' => $name, 'price' => $price]];
            });
    }
}
