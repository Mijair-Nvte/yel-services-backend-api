<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva solicitud</title>
</head>
<body style="margin:0;padding:0;background:#F5EFE3;font-family:'Work Sans',Arial,sans-serif;color:#282828">
<table width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:36px 16px">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:16px;overflow:hidden">
        <tr><td style="background:#E83983;padding:24px 36px;color:#FFFFFF;font-size:20px;font-weight:800">Ya Estoy Listo</td></tr>
        <tr><td style="padding:32px 36px 8px">
            <p style="margin:0 0 12px;font-size:22px;font-weight:800">Nueva solicitud para {{ $request->ally_name }}</p>
            <p style="margin:0;font-size:15px;line-height:1.6;color:#4A4A4A">Esta persona pidió tu servicio en Ya Estoy Listo y aceptó que la contactes directamente.</p>
        </td></tr>
        <tr><td style="padding:20px 36px">
            <table width="100%" cellpadding="0" cellspacing="0" style="font-size:15px">
                @foreach (['Servicio' => $request->service_name, 'Nombre' => $request->name, 'Teléfono' => $request->phone, 'Correo' => $request->email, 'Estado' => $request->state] as $label => $value)
                    <tr>
                        <td style="padding:12px 0;border-bottom:1px solid #E6DFD0;color:#4A4A4A">{{ $label }}</td>
                        <td align="right" style="padding:12px 0;border-bottom:1px solid #E6DFD0;font-weight:700">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        </td></tr>
        <tr><td style="padding:8px 36px 36px">
            <p style="margin:0;padding:16px;border-radius:10px;background:#FBE6EE;font-size:14px;line-height:1.6">Si necesitas documentos fiscales o números de Seguro Social, pídelos por tu canal seguro. No los solicites ni los envíes por este correo.</p>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
