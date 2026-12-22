<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualización de tu seguro</title>
</head>
@php
    $isReferral = $application->purpose === \App\Models\OrgInsuranceApplication::PURPOSE_REFERRAL;
    $status = ['Open' => 'En proceso', 'Won' => 'Aprobado', 'Lost' => 'No aprobado', 'Abandon' => 'Cancelado'][$application->status];
@endphp
<body style="margin:0;padding:0;background:#F5EFE3;font-family:'Work Sans',Arial,sans-serif;color:#282828">
<table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:36px 16px">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:16px;overflow:hidden">
        <tr><td style="background:#E83983;padding:24px 36px;color:#FFFFFF;font-size:20px;font-weight:800">Ya Estoy Listo</td></tr>
        <tr><td style="padding:32px 36px 8px">
            <p style="margin:0 0 12px;font-size:22px;font-weight:800">Hola, {{ $partner->name }}</p>
            <p style="margin:0;font-size:15px;line-height:1.6;color:#4A4A4A">
                @if ($isReferral)
                    La solicitud de seguro de {{ $application->applicant_name }}, a quien referiste, cambió de estado.
                @else
                    Tu solicitud de seguro cambió de estado.
                @endif
            </p>
        </td></tr>
        <tr><td style="padding:20px 36px">
            <p style="margin:0;padding:14px 0;border-top:1px solid #E6DFD0;border-bottom:1px solid #E6DFD0;font-size:15px">Estado: <strong>{{ $status }}</strong></p>
            @if ($application->status === 'Won' && $application->hasCommission())
                <p style="margin:16px 0 0;font-size:15px;line-height:1.6">Ganaste una comisión de <strong>${{ number_format($application->commission_amount, 2) }} USD</strong>.</p>
            @endif
        </td></tr>
        <tr><td style="padding:8px 36px 36px">
            <a href="{{ rtrim(config('app.marketplace_url'), '/') }}/portal/insurance/{{ $application->uid }}" style="display:inline-block;padding:14px 26px;border-radius:10px;background:#C22E6B;color:#FFFFFF;font-weight:700;text-decoration:none">Ver mi solicitud</a>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
