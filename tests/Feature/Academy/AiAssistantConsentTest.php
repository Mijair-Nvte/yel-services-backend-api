<?php

use App\Models\AiReplyReport;
use App\Models\OrgCompany;
use App\Models\User;
use App\Models\UserConsent;
use App\Services\Academy\AcademyChatbotService;
use Illuminate\Database\Schema\Blueprint;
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
    Schema::create('user_profiles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id');
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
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
    (require database_path('migrations/2026_12_28_100000_create_user_consents_table.php'))->up();
    (require database_path('migrations/2026_12_29_100000_create_ai_reply_reports_table.php'))->up();

    $this->company = OrgCompany::forceCreate(['uid' => 'yel', 'name' => 'YEL']);
    $this->user = User::forceCreate(['name' => 'Ana López', 'email' => 'ana@example.com', 'password' => 'x']);
    $this->base = "/api/v1/academy/companies/{$this->company->uid}/chatbot";
    $this->version = config('consents.ai_assistant.current');
});

it('dice que falta el permiso y manda el texto del aviso', function () {
    $this->actingAs($this->user)->getJson("{$this->base}/consent")
        ->assertOk()
        ->assertJson([
            'accepted' => false,
            'version' => $this->version,
            'text' => config("consents.ai_assistant.versions.{$this->version}.text"),
        ]);
});

it('guarda el acepto una sola vez con la copia del texto', function () {
    $this->actingAs($this->user)->postJson("{$this->base}/consent", ['version' => $this->version, 'source' => 'app'])
        ->assertOk()->assertJson(['accepted' => true]);
    $this->actingAs($this->user)->postJson("{$this->base}/consent", ['version' => $this->version])
        ->assertOk();

    $consents = UserConsent::where('type', UserConsent::TYPE_AI_ASSISTANT)->get();
    expect($consents)->toHaveCount(1)
        ->and($consents[0]->method)->toBe(UserConsent::METHOD_BUTTON)
        ->and($consents[0]->text)->toContain('herramientas de IA')
        ->and($consents[0]->org_company_id)->toBe($this->company->id);

    $this->actingAs($this->user)->getJson("{$this->base}/consent")->assertJson(['accepted' => true]);
});

it('rechaza una versión que no existe', function () {
    $this->actingAs($this->user)->postJson("{$this->base}/consent", ['version' => 'inventada'])
        ->assertUnprocessable();
});

it('vuelve a pedir el permiso si se retiró', function () {
    $this->actingAs($this->user)->postJson("{$this->base}/consent", ['version' => $this->version]);
    UserConsent::query()->update(['revoked_at' => now()]);

    $this->actingAs($this->user)->getJson("{$this->base}/consent")->assertJson(['accepted' => false]);
});

it('bloquea el chat sin permiso cuando enforce está activo', function () {
    config(['consents.ai_assistant.enforce' => true]);

    $this->actingAs($this->user)->postJson("{$this->base}/ask", [
        'messages' => [['role' => 'user', 'content' => 'Hola']],
    ])->assertForbidden()->assertJson(['code' => 'AI_CONSENT_REQUIRED']);
});

it('guarda el reporte de una respuesta', function () {
    $this->actingAs($this->user)->postJson("{$this->base}/report", [
        'reply' => 'Con 580 de crédito sí calificas.',
        'reason' => 'wrong',
        'comment' => 'Opinó sobre mi score',
    ])->assertCreated();

    $report = AiReplyReport::sole();
    expect($report->user_id)->toBe($this->user->id)
        ->and($report->reason)->toBe('wrong')
        ->and($report->source)->toBe('app');
});

it('rechaza un motivo de reporte inválido', function () {
    $this->actingAs($this->user)->postJson("{$this->base}/report", ['reply' => 'x', 'reason' => 'nada'])
        ->assertUnprocessable();
});

it('deja los links del asistente como URL sueltas', function () {
    $url = 'https://sociablemortgage.loanzify.io/register/kenneth-test';

    expect(AcademyChatbotService::plainLinks("Precalifica aquí: [{$url}]({$url})."))->toBe("Precalifica aquí: {$url}.")
        ->and(AcademyChatbotService::plainLinks("[Sociable Mortgage]({$url})"))->toBe("Sociable Mortgage: {$url}")
        ->and(AcademyChatbotService::plainLinks('Sin links'))->toBe('Sin links');
});
