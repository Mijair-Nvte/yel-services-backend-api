<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Valida los códigos de un solo uso, bloquea al usuario si falla demasiado y limita cuántos se envían.
 * El límite es por usuario y no por IP: yel-market llama desde un solo servidor.
 */
class OtpGuard
{
    use LimitsAttempts;

    public const LOGIN = 'login';

    public const REGISTER = 'register';

    public const PASSWORD_RESET = 'password_reset';

    private const MAX_ATTEMPTS = 5;

    private const LOCK_SECONDS = 2 * 60 * 60;

    private const MAX_SENDS = 5;

    private const SEND_WINDOW_SECONDS = 60 * 60;

    /** Devuelve si el código es correcto y lo consume. Responde 429 si el usuario está bloqueado. */
    public function verify(string $purpose, int $userId, string $code): bool
    {
        $this->ensureNotLocked($purpose, $userId);

        $otpKey = "{$purpose}_otp_{$userId}";
        $expected = Cache::get($otpKey);

        // Sin un código vigente no hay nada que adivinar: no se cuenta, para que nadie bloquee cuentas ajenas.
        if (! $expected) {
            return false;
        }

        // Se cuenta antes de comparar para que varias peticiones simultáneas no superen el límite.
        $attempts = RateLimiter::hit($this->limiterKey($purpose, $userId), self::LOCK_SECONDS);

        if ($attempts <= self::MAX_ATTEMPTS && hash_equals((string) $expected, $code)) {
            Cache::forget($otpKey);
            RateLimiter::clear($this->limiterKey($purpose, $userId));
            RateLimiter::clear($this->sendKey($purpose, $userId));

            return true;
        }

        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::forget($otpKey);
            $this->ensureNotLocked($purpose, $userId);
        }

        return false;
    }

    /**
     * Se llama justo antes de enviar un código. Sin cuenta se pasa el correo, para responder igual en ambos casos.
     * El registro inicial no lo usa: ahí la cuenta es nueva.
     */
    public function authorizeSend(string $purpose, int|string $account): void
    {
        if (is_int($account)) {
            $this->ensureNotLocked($purpose, $account);
        }

        $key = $this->sendKey($purpose, $account);

        if (RateLimiter::hit($key, self::SEND_WINDOW_SECONDS) > self::MAX_SENDS) {
            $this->rejectUntilAvailable($key, 'otp', 'Pediste demasiados códigos. Podrás pedir otro en :espera.');
        }
    }

    private function ensureNotLocked(string $purpose, int $userId): void
    {
        $key = $this->limiterKey($purpose, $userId);

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $this->rejectUntilAvailable($key, 'otp', 'Demasiados intentos fallidos. Por seguridad, vuelve a intentarlo en :espera.');
        }
    }

    private function sendKey(string $purpose, int|string $account): string
    {
        $account = is_int($account) ? $account : hash('sha256', Str::lower(trim($account)));

        return "otp_sends:{$purpose}:{$account}";
    }

    private function limiterKey(string $purpose, int $userId): string
    {
        return "otp_attempts:{$purpose}:{$userId}";
    }
}
