@extends('emails.layouts.yel', ['brand' => 'group'])

@section('title', 'Nuevo inicio de sesión')
@section('preheader', 'Detectamos un nuevo acceso a tu cuenta.')
@section('badge', 'Alerta de seguridad')

@section('content')
    <h1 class="h1" style="margin:0; font-size:36px; line-height:1.05; font-weight:800; letter-spacing:-1px; color:#022A52;">Nuevo inicio de sesión en tu cuenta</h1>
    <p style="margin:16px 0 0;">Hola <strong style="color:#022A52;">{{ $userName }}</strong>, te informamos que hemos detectado un nuevo acceso a tu cuenta.</p>

    @include('emails.partials.details', [
        'heading' => 'Detalles de la conexión',
        'rows' => [
            'Fecha y hora' => $time.' (Hora Centro)',
            'Dirección IP' => $ip ?? 'No disponible',
            'Dispositivo' => $userAgent ?? 'No disponible',
        ],
    ])

    <p style="margin:24px 0 0; font-size:14px;">Si fuiste tú, no tienes que hacer nada. Si no reconoces esta actividad, por favor <strong style="color:#022A52;">cambia tu contraseña inmediatamente</strong> y contacta al soporte técnico.</p>
@endsection
