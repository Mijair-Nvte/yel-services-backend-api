<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Recuperación de contraseña: el código se cambia por un permiso temporal y ese permiso autoriza el cambio. */
class PasswordResetService
{
    public const TOKEN_MINUTES = 15;

    public function __construct(private OtpGuard $otpGuard, private PasswordGuard $passwordGuard) {}

    /** Devuelve null si el código no es válido. El código queda consumido. */
    public function exchangeCode(int $userId, string $code): ?string
    {
        if (! $this->otpGuard->verify(OtpGuard::PASSWORD_RESET, $userId, $code)) {
            return null;
        }

        $token = Str::random(64);
        Cache::put($this->tokenKey($userId), hash('sha256', $token), now()->addMinutes(self::TOKEN_MINUTES));

        return $token;
    }

    /** El permiso sirve una sola vez. */
    public function consumeToken(int $userId, string $token): bool
    {
        $expected = Cache::get($this->tokenKey($userId));

        if (! $expected || ! hash_equals($expected, hash('sha256', $token))) {
            return false;
        }

        return Cache::forget($this->tokenKey($userId));
    }

    /** Cierra la sesión en todos los dispositivos, por si alguien más tenía acceso a la cuenta. */
    public function changePassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete();
        });

        Cache::forget($this->tokenKey($user->id));
        $this->passwordGuard->clear($user);
    }

    private function tokenKey(int $userId): string
    {
        return "password_reset_token_{$userId}";
    }
}
