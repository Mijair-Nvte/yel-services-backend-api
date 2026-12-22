<?php

namespace App\Http\Requests\Marketplace\Insurance;

use App\Http\Requests\Marketplace\CheckoutRequest;
use App\Models\OrgInsuranceApplication;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InsuranceRequest extends FormRequest
{
    public function rules(): array
    {
        $isReferral = $this->input('purpose') === OrgInsuranceApplication::PURPOSE_REFERRAL;

        return [
            'purpose' => ['required', Rule::in(OrgInsuranceApplication::PURPOSES)],
            'insurance_type' => ['required', 'string', Rule::in(array_keys(config('marketplace.insurance.types')))],
            'applicant_name' => ['required', 'string', 'max:255'],
            // En una solicitud propia se usa el correo de la cuenta, que ya está verificado.
            'applicant_email' => [
                Rule::requiredIf($isReferral),
                'nullable', 'email', 'max:255',
            ],
            'applicant_phone' => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s().-]{7,}$/'],
            'applicant_dob' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before:today'],
            'applicant_address' => ['required', 'string', 'max:255'],
            'applicant_state' => ['required', 'string', Rule::in(CheckoutRequest::US_STATES)],
            // Permiso de la otra persona para compartir sus datos.
            'consent' => [Rule::excludeIf(! $isReferral), 'accepted'],
        ];
    }
}
