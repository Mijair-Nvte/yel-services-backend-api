<?php

namespace App\Http\Resources\Marketplace\Insurance;

use App\Models\OrgInsuranceApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lo único que el cliente ve de su solicitud. Las notas internas no salen de aquí.
 *
 * @mixin OrgInsuranceApplication
 */
class InsuranceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'purpose' => $this->purpose,
            'type' => config('marketplace.insurance.types')[$this->insurance_type] ?? $this->insurance_type,
            'status' => $this->status,
            'applicant_name' => $this->applicant_name,
            'applicant_email' => $this->applicant_email,
            'applicant_phone' => $this->applicant_phone,
            'applicant_state' => $this->applicant_state,
            // null: todavía no hay comisión, o no corresponde.
            'commission' => $this->hasCommission() ? [
                'amount' => $this->commission_amount,
                'status' => $this->commission_status,
            ] : null,
            'submitted_at' => $this->created_at,
        ];
    }
}
