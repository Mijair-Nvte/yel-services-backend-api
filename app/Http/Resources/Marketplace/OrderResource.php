<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un servicio comprado. Nunca exponer comisiones, vendedor, responsables ni notas internas.
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'name' => $this->product_name ?: $this->service?->name,
            'price' => $this->total_amount,
            'state' => $this->customer_state,
            'payment_status' => $this->payment_status,
            // null: el trabajo todavía no tiene orden.
            'work_status' => $this->serviceOrder?->status,
            'purchased_at' => $this->created_at?->toIso8601String(),
            'cover_image_url' => $this->service?->cover_image_url,
            'icon' => $this->service?->category?->icon,
        ];
    }
}
