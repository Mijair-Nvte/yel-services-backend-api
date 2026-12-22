<?php

namespace App\Listeners\Marketplace;

use App\Services\Marketplace\PurchaseService;
use App\Services\Marketplace\StripeCheckout;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Avisos de Stripe sobre pagos de la tienda. No captura errores a propósito:
 * si algo falla, Stripe recibe un error y vuelve a intentar durante varios días.
 */
class HandleMarketplacePayment
{
    public function __construct(private readonly PurchaseService $purchases) {}

    public function handle(WebhookReceived $event): void
    {
        ['type' => $type, 'data' => ['object' => $object]] = $event->payload;

        // El cobro no trae los datos de la compra: se reconoce por su pago.
        if ($type === 'charge.refunded') {
            $this->purchases->markAsRefunded($object);

            return;
        }

        if (! str_starts_with($type, 'checkout.session.')
            || ($object['metadata']['type'] ?? null) !== StripeCheckout::PURCHASE_TYPE) {
            return;
        }

        match ($type) {
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded' => $this->purchases->sync($object),
            'checkout.session.async_payment_failed' => $this->purchases->markAsFailed($object),
            default => null,
        };
    }
}
