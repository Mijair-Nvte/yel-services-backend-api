<?php

use App\Models\OrgCompany;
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
    Schema::create('org_companies', function (Blueprint $table) {
        $table->id();
        $table->string('uid');
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });
    (require database_path('migrations/2026_01_17_211943_create_personal_access_tokens_table.php'))->up();

    $this->company = OrgCompany::forceCreate(['name' => 'Prueba']);
    $this->user = User::withoutEvents(fn () => User::forceCreate([
        'name' => 'Ana',
        'email' => 'ana@example.test',
        'password' => 'clave-original',
        'email_verified_at' => now(),
    ]));
});

dataset('verificaciones', [
    'login' => ['login', '/api/v1/login/verify', 422],
    'recuperación' => ['password_reset', '/api/v1/reset-password', 422],
    'registro' => ['register', '/api/v1/auth/verify-registration', 400],
    'registro de partner' => ['register', '/api/v1/partner/register/verify', 400],
]);

function sendCode(string $url, string $code)
{
    return test()->postJson($url, [
        'user_id' => test()->user->id,
        'otp' => $code,
        'password' => 'clave-nueva-1',
        'password_confirmation' => 'clave-nueva-1',
        'workspace_uid' => test()->company->uid,
    ]);
}

it('bloquea dos horas al quinto fallo, aunque se pida otro código', function (string $purpose, string $url, int $failure) {
    $key = "{$purpose}_otp_{$this->user->id}";
    Cache::put($key, '123456', now()->addMinutes(10));

    foreach (range(1, 4) as $_) {
        sendCode($url, '654321')->assertStatus($failure);
    }
    sendCode($url, '654321')->assertStatus(429)->assertJsonValidationErrors('otp');
    expect(Cache::has($key))->toBeFalse();

    Cache::put($key, '123456', now()->addHours(5));
    sendCode($url, '123456')->assertStatus(429);

    $this->travel(121)->minutes();
    sendCode($url, '123456')->assertOk();
})->with('verificaciones');

it('acepta el código correcto una sola vez y reinicia la cuenta', function (string $purpose, string $url, int $failure) {
    foreach (range(1, 2) as $_) {
        Cache::put("{$purpose}_otp_{$this->user->id}", '012345', now()->addMinutes(10));
        foreach (range(1, 4) as $__) {
            sendCode($url, '654321')->assertStatus($failure);
        }
        sendCode($url, '012345')->assertOk();
        sendCode($url, '012345')->assertStatus($failure);
    }
})->with('verificaciones');

it('no permite bloquear a alguien que no pidió un código', function () {
    foreach (range(1, 10) as $_) {
        sendCode('/api/v1/login/verify', '654321')->assertStatus(422);
    }

    $this->postJson('/api/v1/login', ['email' => $this->user->email, 'password' => 'clave-original'])->assertOk();
});

it('no envía códigos mientras dura el bloqueo y no afecta a los otros usos', function () {
    Cache::put("password_reset_otp_{$this->user->id}", '123456', now()->addMinutes(10));
    foreach (range(1, 5) as $_) {
        sendCode('/api/v1/reset-password', '654321');
    }

    $this->postJson('/api/v1/forgot-password', ['email' => $this->user->email])->assertStatus(429);
    Mail::assertNothingOutgoing();
    $this->postJson('/api/v1/login', ['email' => $this->user->email, 'password' => 'clave-original'])->assertOk();
});
