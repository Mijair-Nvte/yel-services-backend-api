<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\OtpGuard;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    public function __invoke(Request $request, OtpGuard $otpGuard, PasswordResetService $passwordReset)
    {
        // La tienda valida antes el código y envía `reset_token`; YEL Pro envía el código aquí mismo.
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'reset_token' => ['nullable', 'string'],
            'otp' => ['required_without:reset_token', 'nullable', 'numeric'],
            'password' => ['required', 'min:8', 'confirmed'],
        ]);

        $user = User::findOrFail($request->user_id);

        if ($request->filled('reset_token')) {
            if (! $passwordReset->consumeToken($user->id, $request->string('reset_token')->value())) {
                throw ValidationException::withMessages([
                    'reset_token' => ['El tiempo para cambiar la contraseña venció. Pide un código nuevo.'],
                ]);
            }
        } elseif (! $otpGuard->verify(OtpGuard::PASSWORD_RESET, $user->id, (string) $request->otp)) {
            throw ValidationException::withMessages([
                'otp' => ['El código es incorrecto o ha expirado.'],
            ]);
        }

        $passwordReset->changePassword($user, $request->password);

        return response()->json([
            'message' => 'Contraseña actualizada correctamente. Ya puedes iniciar sesión.',
        ]);
    }
}
