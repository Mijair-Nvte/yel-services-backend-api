<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Valida el código de recuperación antes de pedir la contraseña nueva. */
class VerifyResetCodeController extends Controller
{
    public function __invoke(Request $request, PasswordResetService $passwordReset)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'otp' => ['required', 'digits:6'],
        ]);

        $token = $passwordReset->exchangeCode((int) $data['user_id'], (string) $data['otp']);

        if (! $token) {
            throw ValidationException::withMessages([
                'otp' => ['El código es incorrecto o ha expirado.'],
            ]);
        }

        return response()->json(['reset_token' => $token]);
    }
}
