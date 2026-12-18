<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrgCustomer;
use App\Services\Community\CommunityMembershipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AccountController extends Controller
{
    /**
     * 👤 Obtener perfil del usuario autenticado
     */
    public function show()
    {
        $user = Auth::user()->load('profile');

        return response()->json([
            'data' => [
                'id' => $user->id,
                'email' => $user->email,
                'profile' => [
                    'first_name' => optional($user->profile)->first_name,
                    'last_name' => optional($user->profile)->last_name,
                    'phone' => optional($user->profile)->phone,
                    'country' => optional($user->profile)->country,
                    'state' => optional($user->profile)->state,
                    'city' => optional($user->profile)->city,
                    'avatar_url' => optional($user->profile)->avatar_url,
                    'timezone' => optional($user->profile)->timezone,
                    'language' => optional($user->profile)->language,
                ],
            ],
        ]);
    }

    /**
     * ✏️ Actualizar perfil
     */
    public function update(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:30',
            'country' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
        ]);

        $user->profile()->update($validated);

        return response()->json([
            'message' => 'Perfil actualizado correctamente',
            'data' => [
                'profile' => $user->fresh()->profile,
            ],
        ]);
    }

    /**
     * 🖼 Subir avatar
     */
    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|image|max:2048',
        ]);

        $user = Auth::user();

        $path = $request->file('avatar')->store('avatars', 'public');

        $user->profile()->update([
            'avatar' => $path,
        ]);

        return response()->json([
            'message' => 'Avatar actualizado correctamente',
            'avatar_url' => $user->fresh()->profile->avatar_url,
        ]);
    }

    /**
     * ❌ Eliminar cuenta (Apple 5.1.1(v) / Google Play)
     *
     * Borra los datos personales (anonimiza) y hace soft delete.
     * Las inscripciones y ventas se conservan sin datos personales (estadísticas/contabilidad).
     * Las compras siguen en el Apple ID / cuenta de Google: si vuelve a registrarse,
     * puede recuperarlas con "Restaurar compras".
     */
    public function destroy(Request $request)
    {
        $user = Auth::user();
        $userId = $user->id;
        $avatarPath = optional($user->profile)->avatar;

        DB::transaction(function () use ($user) {
            // 1. Cerrar sesión en todos los dispositivos
            $user->tokens()->delete();

            // 2. Borrar datos personales del perfil
            if ($user->profile) {
                $user->profile->forceFill([
                    'first_name' => null,
                    'last_name' => null,
                    'phone' => null,
                    'country' => null,
                    'state' => null,
                    'city' => null,
                    'avatar' => null,
                ])->save();
            }

            // 3. Desvincular del CRM (el lead se queda en el CRM de la empresa, sin cuenta)
            OrgCustomer::where('user_id', $user->id)->update(['user_id' => null]);

            // Salir de los grupos de Comunidad (sus comentarios quedan como "Usuario eliminado")
            app(CommunityMembershipService::class)->leaveAll($user);

            // 4. Anonimizar la cuenta (libera el email para que pueda volver a registrarse)
            $user->forceFill([
                'name' => 'Usuario eliminado',
                'email' => 'deleted_'.$user->id.'_'.now()->timestamp.'@deleted.local',
                'password' => Str::random(64),
                'remember_token' => null,
            ])->save();

            // 5. Soft delete
            $user->delete();
        });

        // Fuera de la transacción: borrar archivo del avatar
        if ($avatarPath) {
            Storage::disk('public')->delete($avatarPath);
        }

        Log::info('Cuenta eliminada por el usuario', ['user_id' => $userId]);

        return response()->json([
            'success' => true,
            'message' => 'Tu cuenta y todos tus datos han sido eliminados correctamente.',
        ]);
    }
}
