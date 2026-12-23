<?php

namespace App\Http\Resources\Marketplace\Referrals;

use App\Models\OrgSale;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Una venta hecha con el código del vendedor. Del cliente solo se muestra "Ana L.":
 * su correo y su teléfono no salen de aquí.
 *
 * @mixin OrgSale
 */
class ReferralSaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uid' => $this->uid,
            'service' => $this->product_name,
            'customer' => $this->customerName(),
            'price' => $this->total_amount,
            'stage' => $this->stage(),
            'commission' => $this->commission_amount,
            // null en las ventas de YEL Pro.
            'percentage' => $this->commission_percentage,
            'sold_at' => ($this->paid_at ?? $this->created_at)?->toIso8601String(),
        ];
    }

    private function stage(): string
    {
        return match (true) {
            $this->payment_status === 'refunded' && $this->commission_status === 'paid' => 'to_deduct',
            in_array($this->payment_status, ['refunded', 'failed'], true) => 'cancelled',
            $this->payment_status === 'pending' => 'awaiting_payment',
            $this->commission_status === 'paid' => 'paid',
            $this->commission_status !== 'pending' => 'not_applicable',
            ($this->paid_at ?? $this->created_at)->gte(now()->startOfMonth()) => 'projected',
            default => 'confirmed',
        };
    }

    private function customerName(): string
    {
        $initial = Str::substr((string) $this->customer?->last_name, 0, 1);

        return trim(($this->customer?->first_name ?: 'Cliente').($initial ? " {$initial}." : ''));
    }
}
