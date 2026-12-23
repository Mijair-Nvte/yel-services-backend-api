<?php

namespace App\Http\Resources\Sales;

/** Datos de la venta que muestran las dos secciones. */
trait DescribesSale
{
    protected function saleData(): array
    {
        return [
            'id' => $this->id,
            'uid' => $this->uid,
            'sold_at' => $this->created_at?->toIso8601String(),
            'service' => $this->product_name,
            'total' => (float) $this->total_amount,
            'payment_status' => $this->payment_status,
            'customer' => $this->customer ? [
                'name' => trim("{$this->customer->first_name} {$this->customer->last_name}"),
                'email' => $this->customer->email,
                'phone' => $this->customer->phone,
            ] : null,
            'seller' => $this->seller ? [
                ...$this->seller->only(['id', 'name', 'email']),
                // null si no está en Vendedores.
                'type' => $this->seller->partnerProfile?->typeSlug(),
            ] : null,
        ];
    }
}
