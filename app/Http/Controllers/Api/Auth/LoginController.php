<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Mail\OtpLoginMail;
use App\Models\User;
use App\Services\Auth\OtpGuard;
use App\Services\Auth\PasswordGuard;
use App\Support\SafeMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function __invoke(Request $request, OtpGuard $otpGuard, PasswordGuard $passwordGuard)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $user = User::where('email', $request->email)->first();

        // 1. Validamos las credenciales
        if (! $passwordGuard->check($user, $request->email, $request->password)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciales incorrectas'],
            ]);
        }

        // 🔒 2. CANDADO DE SEGURIDAD: Verificar si el correo está confirmado
        if (is_null($user->email_verified_at)) {
            return response()->json([
                'message' => 'Tu correo no está verificado. Por favor, completa la verificación.',
                'needs_verification' => true,
            ], 403);
        }
        // 3. Flujo normal de Login (Solo llega aquí si ya verificó su correo)

        // Cuenta de revisión (App Store / Google Play): código fijo y sin correo
        $isReviewAccount = $this->isReviewAccount($user);

        $otpGuard->authorizeSend(OtpGuard::LOGIN, $user->id);

        // Generamos un código OTP de 6 dígitos para LOGIN
        $otp = $isReviewAccount
            ? (string) config('services.app_review.otp')
            : random_int(100000, 999999);

        // Lo guardamos en caché por 10 minutos
        Cache::put('login_otp_'.$user->id, $otp, now()->addMinutes(10));

        if ($isReviewAccount) {
            Log::info('Login de cuenta de revisión', ['user_id' => $user->id, 'ip' => $request->ip()]);
        } else {
            // Enviamos el correo con el código OTP de LOGIN
            SafeMail::send($user->email, new OtpLoginMail($otp, $user->name), ['user_id' => $user->id]);
        }

        return response()->json([
            'message' => 'Código de acceso enviado a tu correo.',
            'require_otp' => true,
            'user_id' => $user->id,
        ]);
    }

    /**
     * Solo aplica si APP_REVIEW_EMAIL y APP_REVIEW_OTP (6 dígitos) están definidos
     * y el correo coincide exactamente. Sin esas variables, no hace nada.
     */
    private function isReviewAccount(User $user): bool
    {
        $email = config('services.app_review.email');
        $otp = (string) config('services.app_review.otp');

        return filled($email)
            && preg_match('/^\d{6}$/', $otp) === 1
            && strcasecmp($user->email, $email) === 0;
    }
}
