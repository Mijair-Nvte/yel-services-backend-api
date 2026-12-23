<?php

namespace App\Http\Resources\Sales;

use App\Enums\SaleOrigin;
use App\Enums\SaleType;
use App\Models\OrgSale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Una venta para la sección Ventas. De la comisión solo se dice si ya se pagó, porque bloquea la edición.
 *
 * @mixin OrgSale
 */
class SaleResource extends JsonResource
{
    use DescribesSale;

    public function toArray(Request $request): array
    {
        return [
            ...$this->saleData(),
            'type' => SaleType::of($this->resource)->label(),
            'origin' => SaleOrigin::of($this->resource)->label(),
            'reference' => $this->source_id,
            'state' => $this->customer_state,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'commission_paid' => $this->commission_status === 'paid',
        ];
    }
}
