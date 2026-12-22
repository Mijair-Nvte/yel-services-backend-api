<?php

use App\Mail\OtpLoginMail;
use App\Mail\OtpPasswordResetMail;
use App\Mail\VerifyRegistrationOtpMail;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    Mail::fake();
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
        $table->softDeletes();
    });
    (require database_path('migrations/2026_01_17_211943_create_personal_access_tokens_table.php'))->up();

    [$this->user, $this->other] = collect(['ana', 'luis'])->map(fn ($name) => User::withoutEvents(fn () => User::forceCreate([
        'name' => $name,
        'email' => "{$name}@example.test",
        'password' => 'clave-original',
        'email_verified_at' => now(),
    ])))->all();
});

function tryLogin(string $email, string $password = 'clave-original')
{
    return test()->postJson('/api/v1/login', ['email' => $email, 'password' => $password]);
}

function askCode(string $endpoint, string $email)
{
    return test()->postJson("/api/v1/{$endpoint}", ['email' => $email]);
}

it('bloquea 15 minutos a la décima contraseña incorrecta, exista o no la cuenta', function (string $email) {
    foreach (range(1, 9) as $_) {
        tryLogin($email, 'incorrecta')->assertStatus(422);
    }
    $message = tryLogin(strtoupper($email), 'incorrecta')->assertStatus(429)->json('errors.email.0');
    expect($message)->toContain('15 minutos')->not->toContain('verific');
    tryLogin($email)->assertStatus(429);
    tryLogin($this->other->email)->assertOk();

    $this->travel(16)->minutes();
    tryLogin($email, 'incorrecta')->assertStatus(422);
})->with(['con cuenta' => 'ana@example.test', 'sin cuenta' => 'nadie@example.test']);

it('reinicia la cuenta al entrar bien y al recuperar la contraseña', function () {
    foreach (range(1, 9) as $_) {
        tryLogin($this->user->email, 'incorrecta');
    }
    tryLogin($this->user->email)->assertOk();
    foreach (range(1, 10) as $_) {
        tryLogin($this->user->email, 'incorrecta');
    }
    tryLogin($this->user->email)->assertStatus(429);

    Cache::put("password_reset_otp_{$this->user->id}", '123456', now()->addMinutes(15));
    $this->postJson('/api/v1/reset-password', [
        'user_id' => $this->user->id, 'otp' => '123456',
        'password' => 'clave-nueva-1', 'password_confirmation' => 'clave-nueva-1',
    ])->assertOk();
    tryLogin($this->user->email, 'clave-nueva-1')->assertOk();
});

it('envía como máximo cinco códigos de recuperación por hora y responde igual sin cuenta', function () {
    foreach ([$this->user->email, 'nadie@example.test'] as $email) {
        foreach (range(1, 5) as $_) {
            askCode('forgot-password', $email)->assertOk();
        }
        askCode('forgot-password', $email)->assertStatus(429)->assertJsonValidationErrors('otp');
    }
    Mail::assertQueued(OtpPasswordResetMail::class, 5);
    askCode('forgot-password', $this->other->email)->assertOk();

    $this->travel(61)->minutes();
    askCode('forgot-password', $this->user->email)->assertOk();
});

it('limita los códigos de registro', function () {
    $this->user->forceFill(['email_verified_at' => null])->saveQuietly();
    foreach (range(1, 5) as $_) {
        askCode('auth/request-verification', $this->user->email)->assertOk();
    }
    askCode('auth/request-verification', $this->user->email)->assertStatus(429);
    Mail::assertQueued(VerifyRegistrationOtpMail::class, 5);
});

it('limita los códigos de acceso, pero no a quien sí completa el acceso', function () {
    foreach (range(1, 7) as $_) {
        tryLogin($this->user->email)->assertOk();
        $this->postJson('/api/v1/login/verify', [
            'user_id' => $this->user->id,
            'otp' => (string) Cache::get("login_otp_{$this->user->id}"),
        ])->assertOk();
    }
    foreach (range(1, 5) as $_) {
        tryLogin($this->user->email)->assertOk();
    }
    $last = Cache::get("login_otp_{$this->user->id}");
    tryLogin($this->user->email)->assertStatus(429);
    expect(Cache::get("login_otp_{$this->user->id}"))->toBe($last);
    Mail::assertQueued(OtpLoginMail::class, 12);
});
