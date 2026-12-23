<?php

namespace App\Exports;

use App\Models\OrgCompany;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reporte en Excel y PDF con las mismas columnas. Los montos van como float: el PDF les pone "$".
 */
abstract class TableReport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithStyles
{
    /** Un PDF más largo tarda demasiado y puede agotar la memoria del servidor. */
    private const PDF_LIMIT = 500;

    public function __construct(private readonly OrgCompany $company, private readonly Builder $query) {}

    abstract protected function title(): string;

    /** @return array<string, float> */
    abstract protected function totals(): array;

    public function query(): Builder
    {
        return clone $this->query;
    }

    public function download(string $format): Response
    {
        $file = str($this->title())->slug().'-'.now()->format('Y-m-d').'.'.$format;

        return $format === 'pdf' ? $this->pdf()->download($file) : Excel::download($this, $file);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }

    /** El texto se guarda como texto: un nombre que empiece con "=" no se ejecuta como fórmula. */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    protected function sum(string $column): float
    {
        return (float) $this->query()->reorder()->toBase()->sum($column);
    }

    private function pdf()
    {
        if ($this->query()->count() > self::PDF_LIMIT) {
            throw ValidationException::withMessages(['format' => 'Hay más de '.self::PDF_LIMIT.' registros para un PDF. Filtra por fecha o descárgalo en Excel.']);
        }
        $logo = public_path('assets/img/logo-reportes-pdf.png');

        return Pdf::loadView('pdf.table-report', [
            'title' => $this->title(),
            'company' => $this->company,
            'headings' => $this->headings(),
            'rows' => $this->query()->get()->map(fn ($sale) => $this->map($sale)),
            'totals' => $this->totals(),
            'logo' => is_file($logo) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logo)) : null,
        ])->setPaper('letter', 'landscape');
    }
}
