<?php

namespace App\Http\Resources\Partner;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendedor en el dashboard. Los datos fiscales no salen aquí: solo en el detalle (SellerDetailResource).
 */
class SellerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->user?->only(['id', 'name', 'email']),
            'type' => $this->typeSlug(),
            'status' => $this->status,
            'referral_code' => $this->referral_code,
            'joined_from_store' => $this->source === 'marketplace',
            'terms_accepted_at' => $this->terms_accepted_at,
            'has_tax_form' => $this->tax_form_type !== null,
            'created_at' => $this->created_at,
            // Solo en la lista: nivel y ganancias (ver ReferralEarnings::attachMonth).
            'performance' => $this->when($this->performance !== null, fn () => $this->performance),
        ];
    }
}
