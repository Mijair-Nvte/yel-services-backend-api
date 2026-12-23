<?php

namespace App\Http\Requests\Sales;

use App\Enums\SaleOrigin;
use App\Enums\SaleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListSalesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'seller_id' => ['nullable', 'integer'],
            'service_id' => ['nullable', 'integer'],
            'payment_status' => ['nullable', Rule::in(['pending', 'paid', 'failed', 'refunded'])],
            'type' => ['nullable', Rule::enum(SaleType::class)],
            'origin' => ['nullable', Rule::enum(SaleOrigin::class)],
            'channel' => ['nullable', Rule::in(['direct', 'seller'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'format' => ['nullable', Rule::in(['xlsx', 'pdf'])],
        ];
    }
}
