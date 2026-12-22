<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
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
    ])))->all();
    Cache::put("password_reset_otp_{$this->user->id}", '123456', now()->addMinutes(15));
});

function verifyResetCode(string $code)
{
    return test()->postJson('/api/v1/forgot-password/verify', ['user_id' => test()->user->id, 'otp' => $code]);
}

function resetPassword(array $credential, ?User $user = null, string $password = 'clave-nueva-1')
{
    return test()->postJson('/api/v1/reset-password', [
        'user_id' => ($user ?? test()->user)->id,
        'password' => $password,
        'password_confirmation' => $password,
        ...$credential,
    ]);
}

it('cambia la contraseña con el permiso una sola vez y cierra todas las sesiones', function () {
    $this->user->createToken('auth_token');
    $this->user->createToken('auth_token');
    $this->other->createToken('auth_token');

    $token = verifyResetCode('123456')->assertOk()->json('reset_token');
    expect($this->user->tokens()->count())->toBe(2);
    verifyResetCode('123456')->assertStatus(422);

    resetPassword(['reset_token' => $token], password: 'corta')->assertStatus(422);
    resetPassword(['reset_token' => $token])->assertOk();

    expect(Hash::check('clave-nueva-1', $this->user->fresh()->password))->toBeTrue()
        ->and($this->user->tokens()->count())->toBe(0)
        ->and($this->other->tokens()->count())->toBe(1);

    resetPassword(['reset_token' => $token])->assertStatus(422)->assertJsonValidationErrors('reset_token');
});

it('rechaza permisos ajenos, inventados o vencidos', function () {
    $token = verifyResetCode('123456')->json('reset_token');

    resetPassword(['reset_token' => $token], $this->other)->assertStatus(422);
    resetPassword(['reset_token' => 'inventado'])->assertStatus(422);
    resetPassword([])->assertStatus(422)->assertJsonValidationErrors('otp');

    $this->travel(16)->minutes();
    resetPassword(['reset_token' => $token])->assertStatus(422);
    expect(Hash::check('clave-original', $this->user->fresh()->password))->toBeTrue();
});

it('bloquea al quinto código incorrecto', function () {
    foreach (range(1, 4) as $_) {
        verifyResetCode('654321')->assertStatus(422);
    }
    verifyResetCode('654321')->assertStatus(429);
    verifyResetCode('123456')->assertStatus(429);
});

it('mantiene el cambio con el código directo que usa YEL Pro y también cierra las sesiones', function () {
    $this->user->createToken('auth_token');

    resetPassword(['otp' => '123456'])->assertOk();

    expect($this->user->tokens()->count())->toBe(0)
        ->and(Hash::check('clave-nueva-1', $this->user->fresh()->password))->toBeTrue();
});
