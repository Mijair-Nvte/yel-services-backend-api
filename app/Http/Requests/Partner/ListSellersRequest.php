<?php

namespace App\Http\Requests\Partner;

use App\Models\OrgSellerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListSellersRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in([OrgSellerType::INTERNAL, OrgSellerType::EXTERNAL])],
            'status' => ['nullable', Rule::in(['pending', 'reviewing', 'approved', 'rejected', 'suspended'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }
}
