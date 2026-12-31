<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Mail\VerifyRegistrationOtpMail;
use App\Models\User;
use App\Services\Auth\OtpGuard;
use App\Support\SafeMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class RequestVerificationController extends Controller
{
    public function __invoke(Request $request, OtpGuard $otpGuard)
    {
        $request->validate(['email' => 'required|email']);
        $user = User::where('email', $request->email)->first();

        if (! $user) {
            return response()->json(['message' => 'Correo no encontrado'], 404);
        }

        if (! is_null($user->email_verified_at)) {
            return response()->json(['message' => 'El correo ya está verificado.'], 400);
        }

        $otpGuard->authorizeSend(OtpGuard::REGISTER, $user->id);

        // Reutilizamos tu lógica de OTP de registro
        $otp = sprintf('%06d', random_int(1, 999999));
        Cache::put('register_otp_'.$user->id, $otp, now()->addMinutes(15));
        SafeMail::send($user->email, new VerifyRegistrationOtpMail($otp, $user->name), ['user_id' => $user->id]);

        return response()->json([
            'message' => 'Código de verificación enviado.',
            'user_id' => $user->id,
        ]);
    }
}
