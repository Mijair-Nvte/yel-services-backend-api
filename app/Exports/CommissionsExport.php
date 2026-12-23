<?php

namespace App\Exports;

class CommissionsExport extends TableReport
{
    private const STATUS = ['paid' => 'Pagada', 'pending' => 'Pendiente', 'not_applicable' => 'No aplica'];

    protected function title(): string
    {
        return 'Reporte de comisiones';
    }

    public function headings(): array
    {
        return ['Vendedor', 'Tipo', 'Fecha de venta', 'Cliente', 'Servicio', 'Venta', 'Pago del cliente', 'Porcentaje', 'Comisión', 'Estado', 'Fecha programada', 'Fecha de pago'];
    }

    public function map($sale): array
    {
        return [
            $sale->seller?->name ?? 'Sin vendedor',
            match ($sale->seller?->partnerProfile?->typeSlug()) {
                'internal' => 'Interno', 'external' => 'Externo', default => '',
            },
            $sale->created_at->format('d/m/Y H:i'),
            trim("{$sale->customer?->first_name} {$sale->customer?->last_name}") ?: 'Sin nombre',
            $sale->product_name ?? '',
            (float) $sale->total_amount,
            SalesExport::PAYMENT[$sale->payment_status] ?? $sale->payment_status,
            $sale->commission_percentage !== null ? (float) $sale->commission_percentage.' %' : '',
            (float) $sale->commission_amount,
            self::STATUS[$sale->commission_status] ?? $sale->commission_status,
            $sale->seller_payout_date?->format('d/m/Y') ?? '',
            $sale->commission_paid_at?->format('d/m/Y') ?? '',
        ];
    }

    protected function totals(): array
    {
        return ['Total de comisiones' => $this->sum('commission_amount')];
    }
}
