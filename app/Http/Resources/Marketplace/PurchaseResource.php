<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Las ventas de un mismo pago, vistas como una sola compra.
 */
class PurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            // Sin ventas: la persona salió de Stripe sin pagar.
            'payment_status' => $this->resource->first()?->payment_status ?? 'unpaid',
            'total_amount' => number_format($this->resource->sum('total_amount'), 2, '.', ''),
            'items' => $this->resource->map(fn ($sale) => [
                'uid' => $sale->uid,
                'service_uid' => $sale->service?->uid,
                'name' => $sale->product_name,
                'price' => $sale->total_amount,
            ]),
        ];
    }
}
