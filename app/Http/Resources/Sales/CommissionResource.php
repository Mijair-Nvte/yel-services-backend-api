<?php

namespace App\Http\Resources\Sales;

use App\Models\OrgSale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrgSale */
class CommissionResource extends JsonResource
{
    use DescribesSale;

    public function toArray(Request $request): array
    {
        return [
            ...$this->saleData(),
            'commission' => [
                'amount' => (float) $this->commission_amount,
                // null si es un monto fijo o si la venta llegó sin porcentaje.
                'percentage' => $this->commission_percentage !== null ? (float) $this->commission_percentage : null,
                'is_manual' => (bool) $this->commission_is_manual,
                'status' => $this->commission_status,
                'payout_date' => $this->seller_payout_date?->toDateString(),
                'paid_at' => $this->commission_paid_at?->toDateString(),
            ],
        ];
    }
}
