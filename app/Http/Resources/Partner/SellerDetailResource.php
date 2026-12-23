<?php

namespace App\Http\Resources\Partner;

use Illuminate\Http\Request;

/** Agrega los datos fiscales. Requiere el permiso `manage_sales`. */
class SellerDetailResource extends SellerResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'tax_form' => $this->tax_form_type
                ? ['type' => $this->tax_form_type, ...collect($this->tax_form_data)->only(['legal_name', 'tax_id', 'phone', 'country', 'state', 'address'])]
                : null,
        ];
    }
}
