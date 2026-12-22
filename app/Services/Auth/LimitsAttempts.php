<?php

namespace App\Services\Auth;

use Carbon\CarbonInterval;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Respuesta 429 común; `:espera` se reemplaza por el tiempo que falta. */
trait LimitsAttempts
{
    private function rejectUntilAvailable(string $key, string $field, string $message): never
    {
        $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
        $wait = CarbonInterval::minutes($minutes)->cascade()->locale('es')->forHumans();

        throw ValidationException::withMessages([
            $field => [str_replace(':espera', $wait, $message)],
        ])->status(429);
    }
}
