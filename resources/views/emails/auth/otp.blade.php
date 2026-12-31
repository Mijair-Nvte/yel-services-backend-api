@extends('emails.layouts.yel', ['brand' => 'group'])

@section('title', 'Verifica tu acceso')
@section('preheader', 'Tu código de inicio de sesión es '.$otp)
@section('badge', 'Inicio de sesión')

@section('content')
    <h1 class="h1" style="margin:0; font-size:36px; line-height:1.05; font-weight:800; letter-spacing:-1px; color:#022A52;">Verifica tu acceso</h1>
    <p style="margin:16px 0 0;">Hola <strong style="color:#022A52;">{{ $userName }}</strong>, para completar tu inicio de sesión, por favor ingresa el siguiente código de verificación:</p>

    @include('emails.partials.code', ['code' => $otp])

    <p style="margin:24px 0 0; font-size:14px;">Este código <strong style="color:#022A52;">expirará en 10 minutos</strong>. Si no intentaste iniciar sesión, puedes ignorar este correo de forma segura.</p>
@endsection
