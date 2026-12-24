<?php

namespace App\Http\Requests\Allies;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** Datos de un aliado, escritos desde el dashboard. */
class AllyRequest extends FormRequest
{
    public function rules(): array
    {
        // El servicio lo presta otra empresa: nunca se anuncia como si fuera de YEL.
        $notAsYel = function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && preg_match('/\byel\W*(tax|impuesto)/iu', $value)) {
                $fail('No uses "YEL Taxes" ni nombres parecidos: el servicio lo presta el aliado.');
            }
        };

        return [
            'name' => ['required', 'string', 'max:255', $notAsYel],
            'topic' => ['required', 'string', 'max:60', $notAsYel],
            'summary' => ['nullable', 'string', 'max:500', $notAsYel],
            'keywords' => ['nullable', 'string', 'max:500'],
            'disclosure' => ['required', 'string', 'max:2000', $notAsYel],
            'terms' => ['required', 'string', 'max:30000', $notAsYel],
            'is_active' => ['required', 'boolean'],
            'notification_emails' => ['present', 'array', 'max:10'],
            'notification_emails.*' => ['required', 'email', 'max:255', 'distinct:ignore_case'],
            'recipient_ids' => ['present', 'array', 'max:50'],
            'recipient_ids.*' => ['integer', 'distinct'],
            'services' => ['required', 'array', 'min:1', 'max:30'],
            'services.*.uid' => ['nullable', 'string'],
            'services.*.name' => ['required', 'string', 'max:120', 'distinct:ignore_case', $notAsYel],
            'services.*.description' => ['nullable', 'string', 'max:300', $notAsYel],
            'services.*.is_active' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'services.required' => 'Agrega al menos un servicio.',
            'services.*.name.required' => 'Cada servicio necesita un nombre.',
            'services.*.name.distinct' => 'Hay dos servicios con el mismo nombre.',
            'notification_emails.*.email' => 'Revisa los correos del aliado: uno no es válido.',
        ];
    }
}
