<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Comprueba la contraseña y frena a quien prueba muchas seguidas.
 * El bloqueo es corto porque cualquiera que conozca un correo podría provocarlo.
 */
class PasswordGuard
{
    use LimitsAttempts;

    private const MAX_ATTEMPTS = 10;

    private const LOCK_SECONDS = 15 * 60;

    // YEL Pro abre otra pantalla si el mensaje contiene "verific": no usar esa palabra.
    private const LOCKED = 'Demasiados intentos. Por seguridad, espera :espera o recupera tu contraseña.';

    /** Los correos sin cuenta se limitan igual, para no revelar cuáles existen. */
    public function check(?User $user, string $email, string $password): bool
    {
        $key = $this->key($user->email ?? $email);

        // Se cuenta antes de comparar para que varias peticiones simultáneas no superen el límite.
        $attempts = RateLimiter::hit($key, self::LOCK_SECONDS);

        if ($attempts <= self::MAX_ATTEMPTS && $user && Hash::check($password, $user->password)) {
            RateLimiter::clear($key);

            return true;
        }

        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->rejectUntilAvailable($key, 'email', self::LOCKED);
        }

        return false;
    }

    public function clear(User $user): void
    {
        RateLimiter::clear($this->key($user->email));
    }

    private function key(string $email): string
    {
        return 'password_attempts:'.hash('sha256', Str::lower(trim($email)));
    }
}
