<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Mail\LoginSuccessfulMail;
use App\Models\User;
use App\Services\Auth\OtpGuard;
use App\Support\SafeMail;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VerifyOtpController extends Controller
{
    public function __invoke(Request $request, OtpGuard $otpGuard)
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'otp' => ['required', 'numeric', 'digits:6'],
        ]);

        // Verificamos el código; si es correcto queda eliminado para que no se pueda reusar
        if (! $otpGuard->verify(OtpGuard::LOGIN, (int) $request->user_id, (string) $request->otp)) {
            throw ValidationException::withMessages([
                'otp' => ['El código es incorrecto o ha expirado.'],
            ]);
        }

        $user = User::find($request->user_id);

        // Creamos el token de acceso real
        $token = $user->createToken('auth_token')->plainTextToken;

        // Enviamos el correo de aviso de inicio de sesión exitoso
        // Es buena práctica pasar la IP y el User-Agent para mayor contexto
        // Si este aviso falla, la persona igual entra
        SafeMail::send($user->email, new LoginSuccessfulMail(
            $user->name,
            $request->ip(),
            $request->header('User-Agent')
        ), ['user_id' => $user->id]);

        return response()->json([
            'message' => 'Login exitoso',
            'user' => $user,
            'token' => $token,
        ]);
    }
}
