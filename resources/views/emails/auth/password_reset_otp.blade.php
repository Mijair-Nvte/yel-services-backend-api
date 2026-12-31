@extends('emails.layouts.yel', ['brand' => 'group'])

@section('title', 'Restablece tu contraseña')
@section('preheader', 'Tu código para restablecer tu contraseña es '.$otp)
@section('badge', 'Seguridad de cuenta')

@section('content')
    <h1 class="h1" style="margin:0; font-size:36px; line-height:1.05; font-weight:800; letter-spacing:-1px; color:#022A52;">Restablece tu contraseña</h1>
    <p style="margin:16px 0 0;">Hola <strong style="color:#022A52;">{{ $userName }}</strong>, hemos recibido una solicitud para restablecer la contraseña de tu cuenta. Por favor, ingresa el siguiente código de seguridad en la aplicación para continuar:</p>

    @include('emails.partials.code', ['code' => $otp])

    <p style="margin:24px 0 0; font-size:14px;">Este código <strong style="color:#022A52;">expirará en 15 minutos</strong> por motivos de seguridad. Si tú no solicitaste un restablecimiento de contraseña, puedes ignorar este correo de forma segura. Tu cuenta seguirá protegida.</p>
@endsection
