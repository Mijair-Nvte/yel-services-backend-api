<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeAffiliateMail;
use App\Models\OrgCompany;
use App\Models\User;
use App\Services\Auth\OtpGuard;
use App\Support\SafeMail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;

class VerifyRegistrationController extends Controller
{
    public function __invoke(Request $request, OtpGuard $otpGuard)
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'otp' => ['required', 'string', 'size:6'],
            // 💡 Lo hacemos 'nullable' para que sea universal
            'workspace_uid' => ['nullable', 'exists:org_companies,uid'],
        ]);

        $user = User::findOrFail($request->user_id);

        // Si el código es correcto queda eliminado
        if (! $otpGuard->verify(OtpGuard::REGISTER, $user->id, $request->otp)) {
            return response()->json([
                'message' => 'El código de verificación es inválido o ha expirado.',
            ], 400);
        }

        // 🔒 1. El modo 100% oficial de Laravel
        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        // 3. Generar el Token de sesión final (¡Auto-login!)
        $token = $user->createToken('auth_token')->plainTextToken;

        // 4. Lógica de bienvenida separada por casos
        if ($request->filled('workspace_uid')) {
            // Caso Yel Pro / Partners (Traen workspace_uid)
            $company = OrgCompany::where('uid', $request->workspace_uid)->first();
            SafeMail::send($user->email, new WelcomeAffiliateMail($user, $company), ['user_id' => $user->id]);
        } else {
            // Caso App Móvil / Dashboard (Podrías poner un correo de bienvenida genérico aquí luego)
        }

        return response()->json([
            'message' => 'Correo verificado y sesión iniciada correctamente.',
            'user' => $user,
            'token' => $token,
        ], 200);
    }
}
