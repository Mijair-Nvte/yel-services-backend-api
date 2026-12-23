<?php

namespace App\Http\Requests\Sales;

use App\Models\OrgSellerType;
use App\Services\Sales\CommissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListCommissionsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::in(array_keys(CommissionService::VIEWS))],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'seller_id' => ['nullable', 'integer'],
            'seller_type' => ['nullable', Rule::in([OrgSellerType::INTERNAL, OrgSellerType::EXTERNAL])],
            'schedule' => ['nullable', Rule::in(['overdue', 'unscheduled'])],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'format' => ['nullable', Rule::in(['xlsx', 'pdf'])],
        ];
    }
}
