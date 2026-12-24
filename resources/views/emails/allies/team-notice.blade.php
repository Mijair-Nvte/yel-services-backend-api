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
            <p style="margin:0;font-size:15px;line-height:1.6;color:#4A4A4A">Alguien pidió un servicio de este aliado en la tienda. Por privacidad, los datos del cliente solo se ven en el dashboard.</p>
        </td></tr>
        <tr><td style="padding:24px 36px 36px">
            <a href="{{ $dashboardUrl }}" style="display:inline-block;padding:14px 26px;border-radius:10px;background:#C22E6B;color:#FFFFFF;font-weight:700;text-decoration:none">Ver la solicitud</a>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
