<?php

namespace App\Http\Requests\Marketplace;

use Illuminate\Foundation\Http\FormRequest;

class ProfileRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Juntos forman users.name, que admite 255 caracteres.
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['present', 'nullable', 'string', 'max:100'],
            'phone' => ['present', 'nullable', 'string', 'max:30', 'regex:/^\+?[\d\s().-]{7,}$/'],
        ];
    }
}
