<?php

namespace App\Http\Resources\Marketplace;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Solo datos públicos: nunca exponer Stripe, comisiones, responsables ni ventas.
 */
class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'unavailable_states' => $this->unavailable_states,
            'cover_image_url' => $this->cover_image_url,
            'category' => CategoryResource::make($this->whenLoaded('category')),
        ];
    }
}
