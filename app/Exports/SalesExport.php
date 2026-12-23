<?php

namespace App\Exports;

use App\Enums\SaleOrigin;
use App\Enums\SaleType;

class SalesExport extends TableReport
{
    public const PAYMENT = ['paid' => 'Pagado', 'pending' => 'Pendiente', 'failed' => 'Fallido', 'refunded' => 'Reembolsado'];

    protected function title(): string
    {
        return 'Reporte de ventas';
    }

    public function headings(): array
    {
        return ['Fecha', 'Cliente', 'Correo', 'Teléfono', 'Producto', 'Tipo', 'Monto', 'Pago del cliente', 'Vendedor', 'Origen'];
    }

    public function map($sale): array
    {
        return [
            $sale->created_at->format('d/m/Y H:i'),
            trim("{$sale->customer?->first_name} {$sale->customer?->last_name}") ?: 'Sin nombre',
            $sale->customer?->email ?? '',
            $sale->customer?->phone ?? '',
            $sale->product_name ?? '',
            SaleType::of($sale)->label(),
            (float) $sale->total_amount,
            self::PAYMENT[$sale->payment_status] ?? $sale->payment_status,
            $sale->seller?->name ?? 'Venta directa',
            SaleOrigin::of($sale)->label(),
        ];
    }

    protected function totals(): array
    {
        return [
            'Total cobrado' => (float) $this->query()->where('payment_status', 'paid')->sum('total_amount'),
            'Total de la lista' => $this->sum('total_amount'),
        ];
    }
}
