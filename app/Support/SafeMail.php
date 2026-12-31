<?php

namespace App\Support;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Envía un correo sin romper el flujo: si falla (proveedor caído, cola sin conexión),
 * se registra en el log y el registro, el login o el pago siguen su curso.
 */
class SafeMail
{
    /**
     * @param  array<string, mixed>  $context  Datos extra para el log (ej. user_id)
     */
    public static function send(?string $to, Mailable $mail, array $context = []): bool
    {
        if (! $to) {
            return false;
        }

        try {
            Mail::to($to)->send($mail);

            return true;
        } catch (\Throwable $e) {
            Log::error('No se pudo enviar el correo '.class_basename($mail), [
                ...$context,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
