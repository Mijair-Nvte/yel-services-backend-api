<?php

namespace App\Http\Requests\Sales;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Se envía el porcentaje o el monto fijo, no los dos. */
class UpdateCommissionRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(['pending', 'paid', 'not_applicable'])],
            'commission_percentage' => ['sometimes', 'numeric', 'between:0,100', 'prohibits:commission_amount'],
            'commission_amount' => ['sometimes', 'numeric', 'between:0,99999999.99'],
            'seller_payout_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'commission_paid_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
