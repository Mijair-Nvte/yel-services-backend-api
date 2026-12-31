@extends('emails.layouts.yel', ['brand' => 'group'])

@section('title', 'Verifica tu cuenta')
@section('preheader', 'Tu código para verificar tu cuenta es '.$otp)
@section('badge', 'Código de seguridad')

@section('content')
    <h1 class="h1" style="margin:0; font-size:36px; line-height:1.05; font-weight:800; letter-spacing:-1px; color:#022A52;">Verifica tu cuenta</h1>
    <p style="margin:16px 0 0;">Hola <strong style="color:#022A52;">{{ $name }}</strong>, para completar tu registro y verificar tu dirección de correo electrónico, por favor ingresa el siguiente código de seguridad en la pantalla de verificación:</p>

    @include('emails.partials.code', ['code' => $otp])

    <p style="margin:24px 0 0; font-size:14px;">Este código <strong style="color:#022A52;">expirará en 15 minutos</strong> por motivos de seguridad. Si tú no iniciaste este registro, puedes ignorar este correo de forma segura.</p>
@endsection
