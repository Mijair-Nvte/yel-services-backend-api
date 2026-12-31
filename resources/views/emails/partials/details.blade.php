{{-- Tabla de detalles en caja crema. Variables: $heading, $rows (etiqueta => valor) --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:24px;">
    <tr>
        <td style="padding:22px 24px 8px; border-radius:24px; background-color:#F9F6ED;">
            <div style="font-size:12px; font-weight:700; letter-spacing:1px; text-transform:uppercase; color:#C81E66; margin-bottom:6px;">{{ $heading }}</div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                @foreach ($rows as $label => $value)
                    <tr>
                        <td class="label" valign="top" width="140" style="width:140px; padding:14px 16px 14px 0; font-size:14px; line-height:1.55; color:#444444; {{ $loop->first ? '' : 'border-top:1px solid #E7E1D0;' }}">{{ $label }}</td>
                        <td valign="top" style="padding:14px 0; font-size:14px; line-height:1.55; font-weight:600; color:#022A52; word-break:break-word; {{ $loop->first ? '' : 'border-top:1px solid #E7E1D0;' }}">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
