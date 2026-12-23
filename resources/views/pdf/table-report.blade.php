<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; font-size: 9px; color: #334155; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .header { border-bottom: 3px solid #1a1a1a; margin-bottom: 16px; }
        .header td { padding-bottom: 10px; vertical-align: bottom; }
        .header h1 { margin: 0; font-size: 18px; color: #1a1a1a; }
        .right { text-align: right; }
        .rows th { background: #1a1a1a; color: #fff; text-align: left; padding: 7px 5px; font-size: 8px; }
        .rows td { padding: 6px 5px; border-bottom: 1px solid #e2e8f0; }
        .rows tr:nth-child(even) td { background: #f8fafc; }
        .rows .money { text-align: right; white-space: nowrap; }
        .totals { width: 260px; margin: 16px 0 0 auto; }
        .totals td { padding: 4px 5px; font-size: 11px; }
        .totals .money { text-align: right; font-weight: bold; color: #e91e63; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td>
                @if ($logo)
                    <img src="{{ $logo }}" alt="" style="width: 150px;">
                @else
                    <strong>{{ $company->name }}</strong>
                @endif
            </td>
            <td class="right">
                <h1>{{ $title }}</h1>
                {{ now()->format('d/m/Y H:i') }} · {{ $rows->count() }} registros
            </td>
        </tr>
    </table>

    <table class="rows">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $value)
                        @if (is_float($value))
                            <td class="money">${{ number_format($value, 2) }}</td>
                        @else
                            <td>{{ $value }}</td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @foreach ($totals as $label => $total)
            <tr>
                <td>{{ $label }}</td>
                <td class="money">${{ number_format($total, 2) }}</td>
            </tr>
        @endforeach
    </table>
</body>
</html>
