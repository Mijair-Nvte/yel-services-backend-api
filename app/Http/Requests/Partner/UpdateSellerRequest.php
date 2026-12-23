<?php

namespace App\Http\Requests\Partner;

use App\Models\OrgSellerType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Un cambio a la vez: el tipo o el estado. */
class UpdateSellerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required_without:status', 'prohibits:status', Rule::in([OrgSellerType::INTERNAL, OrgSellerType::EXTERNAL])],
            'status' => ['required_without:type', Rule::in(['approved', 'suspended'])],
        ];
    }
}
