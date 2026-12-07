<?php

namespace App\Services\Academy;

use Illuminate\Support\Facades\Http;

/**
 * Consulta en RevenueCat (servidor a servidor) qué compró un usuario.
 * El backend nunca confía en lo que diga la app: siempre verifica aquí.
 */
class RevenueCatService
{
    private const BASE_URL = 'https://api.revenuecat.com/v1';

    /**
     * IDs de productos de compra única (non-consumables) que tiene el usuario.
     * El App User ID en RevenueCat es el ID del usuario en Laravel.
     *
     * @return array<int, string>
     *
     * @throws \Throwable si RevenueCat no responde o falta la secret key
     */
    public function purchasedProductIds(string $appUserId): array
    {
        $secretKey = config('services.revenuecat.secret_key');

        if (blank($secretKey)) {
            throw new \RuntimeException('Falta REVENUECAT_SECRET_KEY en el .env');
        }

        $response = Http::withToken($secretKey)
            ->acceptJson()
            ->timeout(10)
            ->retry(2, 300, throw: false)
            ->get(self::BASE_URL.'/subscribers/'.rawurlencode($appUserId));

        $response->throw();

        /** @var array<string, array<int, array<string, mixed>>> $nonSubscriptions */
        $nonSubscriptions = $response->json('subscriber.non_subscriptions', []);

        // Clave = product ID; valor = lista de transacciones de ese producto
        return array_keys(array_filter(
            $nonSubscriptions,
            fn ($transactions) => is_array($transactions) && count($transactions) > 0
        ));
    }
}
