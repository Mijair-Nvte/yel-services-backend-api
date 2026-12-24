<?php

namespace App\Http\Requests\Marketplace\Allies;

use App\Http\Requests\Marketplace\CheckoutRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Solo datos de contacto: no agregar documentos, Seguro Social ni mensajes libres. */
class SubmitAllyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'service_uid' => ['required', 'string', 'max:40'],
            // Sin números, para que nadie escriba aquí su Seguro Social.
            'name' => ['required', 'string', 'max:255', 'not_regex:/\d/'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s().-]+$/', function ($attribute, $value, $fail) {
                // El Seguro Social tiene 9 dígitos; un teléfono, al menos 10.
                if (strlen(preg_replace('/\D/', '', (string) $value)) < 10) {
                    $fail('Escribe el teléfono completo, con código de área.');
                }
            }],
            'state' => ['required', 'string', Rule::in(CheckoutRequest::US_STATES)],
            'terms_version' => ['required', 'integer'],
            'terms' => ['required', 'accepted'],
        ];
    }
}
