<?php

namespace App\Http\Requests\Marketplace;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    private const MAX_SERVICES = 20;

    public const US_STATES = [
        'AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY',
        'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO', 'MT', 'NE', 'NV', 'NH', 'NJ', 'NM', 'NY', 'NC', 'ND',
        'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY',
    ];

    public function rules(): array
    {
        return [
            'state' => ['required', 'string', Rule::in(self::US_STATES)],
            'service_uids' => ['required', 'array', 'max:'.self::MAX_SERVICES],
            'service_uids.*' => ['required', 'string', 'distinct'],
            // Uno que no existe se ignora al registrar la venta: nunca impide comprar.
            'referral_code' => ['nullable', 'string', 'max:50'],
        ];
    }
}
