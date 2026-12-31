{{--
    Plantilla base de correos YEL (diseño YEL Academy).
    Hecha con tablas y estilos en línea para que se vea igual en Gmail, Outlook y Apple Mail.

    Secciones:
      - title    (texto)  título de la pestaña / vista previa
      - preheader (texto) línea que muestran los clientes de correo junto al asunto
      - badge    (texto)  etiqueta rosa arriba a la derecha
      - content  (html)   cuerpo del correo
      - footer   (html)   pie azul; por defecto "© YEL GROUP, LLC"
    Variable:
      - $brand: 'academy' (logo YEL Academy) | 'group' (logo YEL Group, correos compartidos)
--}}
@php
    $brand = $brand ?? 'group';
    $logoFile = $brand === 'academy' ? 'assets/img/YEL_Academy_Color.png' : 'assets/img/YEL_Group_Navy.png';
    $logoAlt = $brand === 'academy' ? 'Ya Estoy Listo Academy' : 'YEL Group';
    // Logo incrustado en el correo: no depende de que la URL pública cargue
    $logoSrc = isset($message) ? $message->embed(public_path($logoFile)) : url($logoFile);
    $logoWidth = $brand === 'academy' ? 180 : 170;
    $logoHeight = $brand === 'academy' ? 40 : 24;
@endphp
<!DOCTYPE html>
<html lang="es" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title')</title>
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,400..900&display=swap" rel="stylesheet">
    <style>
        body { margin: 0; padding: 0; background-color: #F9F6ED; }
        table { border-collapse: collapse; }
        img { border: 0; line-height: 100%; outline: none; text-decoration: none; }
        a { color: #C81E66; }
        .footer a { color: #FFFFFF; }
        @media only screen and (max-width: 620px) {
            .wrapper { padding: 16px 8px !important; }
            .pad { padding-left: 24px !important; padding-right: 24px !important; }
            .h1 { font-size: 30px !important; }
            .code { font-size: 40px !important; letter-spacing: 8px !important; }
            .badge-cell { display: none !important; }
            .label { width: 110px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#F9F6ED;">
    {{-- Preheader: texto que algunos clientes muestran junto al asunto --}}
    <div style="display:none; max-height:0; overflow:hidden; opacity:0; color:#F9F6ED; font-size:1px; line-height:1px;">@yield('preheader')</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F9F6ED;">
        <tr>
            <td class="wrapper" align="center" style="padding:40px 16px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"
                    style="width:100%; max-width:600px; background-color:#FFFFFF; border:1px solid #E7E1D0; border-radius:28px; overflow:hidden; font-family:'Archivo', Arial, Helvetica, sans-serif; color:#444444;">

                    {{-- Encabezado: logo + etiqueta --}}
                    <tr>
                        <td class="pad" style="padding:28px 40px; border-bottom:1px solid #E7E1D0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="left" valign="middle">
                                        <img src="{{ $logoSrc }}" alt="{{ $logoAlt }}" width="{{ $logoWidth }}" height="{{ $logoHeight }}"
                                            style="display:block; width:{{ $logoWidth }}px; height:{{ $logoHeight }}px;">
                                    </td>
                                    @hasSection('badge')
                                        <td class="badge-cell" align="right" valign="middle">
                                            <span style="display:inline-block; padding:8px 14px; border-radius:999px; background-color:#FDE7F0; color:#C81E66; font-size:12px; line-height:16px; font-weight:700; letter-spacing:0.5px; text-transform:uppercase; white-space:nowrap;">@yield('badge')</span>
                                        </td>
                                    @endif
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Cuerpo --}}
                    <tr>
                        <td class="pad" style="padding:36px 40px 40px; font-size:16px; line-height:1.65; color:#444444;">
                            @yield('content')
                        </td>
                    </tr>

                    {{-- Pie --}}
                    <tr>
                        <td class="footer pad" align="center" style="padding:26px 40px; background-color:#022A52; color:#C4D2E0; font-size:13px; line-height:1.5;">
                            @hasSection('footer')
                                @yield('footer')
                            @else
                                &copy; {{ date('Y') }} YEL GROUP, LLC. Todos los derechos reservados.
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
