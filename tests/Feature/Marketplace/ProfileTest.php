<?php

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    $table = fn (string $name, array $columns) => Schema::create($name, function (Blueprint $t) use ($columns) {
        $t->id();
        array_map(fn ($column) => $t->string($column)->nullable(), $columns);
        $t->foreignId('user_id')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });
    $table('users', ['name', 'email', 'password']);
    $table('user_profiles', ['first_name', 'last_name', 'phone', 'country', 'state', 'city', 'avatar', 'timezone', 'language']);

    $this->user = User::forceCreate(['name' => 'Ana López Ruiz', 'email' => 'ana@cliente.test']);
    $this->url = '/api/v1/marketplace/wsk_1/profile';
});

it('pide sesión', function () {
    $this->getJson($this->url)->assertUnauthorized();
    $this->putJson($this->url, [])->assertUnauthorized();
});

it('usa el nombre de la cuenta si el perfil está vacío', function () {
    Sanctum::actingAs($this->user);

    $this->getJson($this->url)->assertOk()->assertExactJson(['data' => [
        'email' => 'ana@cliente.test', 'first_name' => 'Ana', 'last_name' => 'López Ruiz', 'phone' => null,
    ]]);
});

it('actualiza el perfil y el nombre de la cuenta, y nada más', function () {
    $other = User::forceCreate(['name' => 'Luis', 'email' => 'luis@cliente.test']);
    $this->user->profile->update(['city' => 'Miami']);
    Sanctum::actingAs($this->user);

    $this->putJson($this->url, [
        'first_name' => 'Ana María', 'last_name' => null, 'phone' => '+1 (555) 000-1111', 'email' => 'otro@correo.test',
    ])->assertOk()->assertJsonPath('data.first_name', 'Ana María')->assertJsonPath('data.last_name', null);

    expect($this->user->fresh())->name->toBe('Ana María')->email->toBe('ana@cliente.test')
        ->and($this->user->fresh()->profile)->city->toBe('Miami')->phone->toBe('+1 (555) 000-1111')
        ->and($other->fresh()->name)->toBe('Luis')
        ->and(UserProfile::count())->toBe(2);
});

it('rechaza datos inválidos', function (array $data) {
    Sanctum::actingAs($this->user);

    $this->putJson($this->url, ['first_name' => 'Ana', 'last_name' => null, 'phone' => null, ...$data])->assertUnprocessable();
    expect($this->user->fresh()->name)->toBe('Ana López Ruiz');
})->with([
    'sin nombre' => [['first_name' => '  ']],
    'nombre largo' => [['first_name' => str_repeat('a', 101)]],
    'teléfono con letras' => [['phone' => 'llámame']],
]);
