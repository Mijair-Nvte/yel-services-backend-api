<?php

use App\Models\OrgCompany;
use App\Models\User;
use App\Models\UserConsent;
use Illuminate\Database\Schema\Blueprint;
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
        $table->timestamp('password_set_at')->nullable();
        $table->rememberToken();
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('user_profiles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
        $table->string('phone', 30)->nullable();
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
    Schema::create('org_customers', function (Blueprint $table) {
        $table->id();
        $table->string('uid')->nullable();
        $table->foreignId('org_company_id');
        $table->foreignId('user_id')->nullable();
        $table->string('contact_id')->nullable();
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
        $table->string('email')->nullable();
        $table->string('phone')->nullable();
        $table->json('metadata')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    (require database_path('migrations/2026_12_28_100000_create_user_consents_table.php'))->up();

    $this->company = OrgCompany::forceCreate(['name' => 'YEL']);
});

function registerStudent(array $overrides = [])
{
    return test()->postJson('/api/v1/register', [
        'name' => 'Ana López',
        'email' => 'ana@example.test',
        'password' => 'clave-segura-1',
        'password_confirmation' => 'clave-segura-1',
        'source' => 'yel_mobile',
        'company_uid' => test()->company->uid,
        'consent_version' => 'registration-2026-12',
        'accept_terms' => true,
        ...$overrides,
    ]);
}

it('guarda términos, SMS y el aviso de correo con el texto exacto que vio la persona', function () {
    registerStudent(['sms_consent' => true, 'phone' => '+1 (214) 555-0100'])->assertCreated();

    $user = User::where('email', 'ana@example.test')->firstOrFail();
    $consents = $user->consents()->get()->keyBy('type');

    expect($consents)->toHaveCount(3)
        ->and($consents[UserConsent::TYPE_TERMS]->granted)->toBeTrue()
        ->and($consents[UserConsent::TYPE_TERMS]->text)->toContain('mayor de 18 años')
        ->and($consents[UserConsent::TYPE_TERMS]->document_urls['terms'])->toBe('https://www.yaestoylisto.com/terms-and-conditions/')
        ->and($consents[UserConsent::TYPE_MARKETING_SMS]->granted)->toBeTrue()
        ->and($consents[UserConsent::TYPE_MARKETING_SMS]->phone)->toBe('+1 (214) 555-0100')
        ->and($consents[UserConsent::TYPE_MARKETING_SMS]->text)->toContain('Responde STOP')
        ->and($consents[UserConsent::TYPE_MARKETING_EMAIL]->method)->toBe(UserConsent::METHOD_NOTICE)
        ->and($consents->every(fn ($c) => $c->org_company_id === $this->company->id && $c->source === 'yel_mobile'))->toBeTrue()
        ->and($user->profile->phone)->toBe('+1 (214) 555-0100');
});

it('guarda el "no" del SMS sin teléfono cuando la casilla queda sin marcar', function () {
    registerStudent()->assertCreated();

    $sms = User::firstOrFail()->consents()->where('type', UserConsent::TYPE_MARKETING_SMS)->firstOrFail();

    expect($sms->granted)->toBeFalse()->and($sms->phone)->toBeNull();
});

it('rechaza el registro si no acepta los términos', function () {
    registerStudent(['accept_terms' => false])->assertStatus(422)->assertJsonValidationErrors('accept_terms');

    expect(User::count())->toBe(0);
});

it('acepta el permiso de SMS sin teléfono, como lo envía la app', function () {
    registerStudent(['sms_consent' => true])->assertCreated();

    $sms = User::firstOrFail()->consents()->where('type', UserConsent::TYPE_MARKETING_SMS)->firstOrFail();

    expect($sms->granted)->toBeTrue()->and($sms->phone)->toBeNull();
});

it('rechaza un teléfono con formato inválido si se envía', function () {
    registerStudent(['sms_consent' => true, 'phone' => 'no-es-numero'])->assertStatus(422)->assertJsonValidationErrors('phone');
});

it('rechaza una versión de texto desconocida', function () {
    registerStudent(['consent_version' => 'inventada'])->assertStatus(422)->assertJsonValidationErrors('consent_version');
});

it('sigue registrando sin consentimientos a quien todavía no los envía (ej. Créalo)', function () {
    registerStudent(['consent_version' => null, 'accept_terms' => null, 'sms_consent' => true])->assertCreated();

    expect(UserConsent::count())->toBe(0);
});

it('crea la cuenta aunque falle el correo del código', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Proveedor de correo caído'));

    registerStudent()->assertCreated();

    expect(User::where('email', 'ana@example.test')->exists())->toBeTrue();
});
