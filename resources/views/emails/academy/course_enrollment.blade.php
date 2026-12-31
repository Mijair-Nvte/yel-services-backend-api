@extends('emails.layouts.yel', ['brand' => 'academy'])

@section('title', 'Nueva inscripción')
@section('preheader', 'Ya tienes acceso a '.$course->title.'.')
@section('badge', 'Nueva inscripción')

@section('content')
    <h1 class="h1" style="margin:0; font-size:36px; line-height:1.05; font-weight:800; letter-spacing:-1px; color:#022A52;">¡Felicidades por dar el siguiente paso!</h1>
    <p style="margin:16px 0 0;">Hola <strong style="color:#022A52;">{{ $user->name }}</strong>,
        @if ($paid)
            tu pago se realizó con éxito y ya tienes acceso a nuestro curso.
        @else
            te has inscrito exitosamente de forma gratuita a nuestro curso.
        @endif
    </p>

    @include('emails.partials.details', [
        'heading' => 'Detalles del curso',
        'rows' => [
            'Curso' => $course->title,
            'Modalidad' => $paid ? 'Curso de pago' : 'Acceso Gratuito',
            'Fecha de Alta' => now()->locale('es')->translatedFormat('d M, Y'),
        ],
    ])

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:20px;">
        <tr>
            <td style="padding:20px 24px; border-radius:24px; background-color:#FDE7F0;">
                <div style="font-size:16px; font-weight:800; color:#022A52;">¿Qué sigue?</div>
                <p style="margin:6px 0 0; font-size:14px; line-height:1.65;">Ya puedes acceder a todos los módulos y recursos del curso. <strong style="color:#022A52;">Comienza a aprender a tu propio ritmo desde tu aplicación o panel.</strong></p>
            </td>
        </tr>
    </table>
@endsection

@section('footer')
    YEL Academy &middot; {{ $company->name }} &middot; <a href="mailto:soporte@yaestoylisto.com" style="color:#FFFFFF;">soporte@yaestoylisto.com</a>
@endsection
