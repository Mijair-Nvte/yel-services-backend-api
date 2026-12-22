<?php

use App\Jobs\ProcessModuleAutomations;
use App\Mail\InsuranceStatusUpdatedMail;
use App\Models\OrgCompany;
use App\Models\OrgCustomer;
use App\Models\OrgInsuranceApplication;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false, 'services.ghl.status_webhook_secret' => 'clave-de-prueba']);
    Queue::fake();
    Mail::fake();

    $table = function (string $name, array $strings, array $ids = [], ?Closure $extra = null) {
        Schema::create($name, function (Blueprint $t) use ($strings, $ids, $extra) {
            $t->id();
            array_map(fn ($column) => $t->string($column)->nullable(), $strings);
            array_map(fn ($column) => $t->foreignId($column)->nullable(), $ids);
            $extra && $extra($t);
            $t->timestamps();
            $t->softDeletes();
        });
    };
    $table('users', ['name', 'email', 'password']);
    $table('user_profiles', ['uid', 'first_name', 'last_name', 'phone'], ['user_id']);
    $table('org_companies', ['uid', 'name']);
    $table('org_customers', ['uid', 'contact_id', 'first_name', 'last_name', 'email', 'phone', 'metadata'], ['org_company_id', 'user_id']);
    $table('org_insurance_applications', [
        'uid', 'source', 'insurance_type', 'status', 'applicant_name', 'applicant_email', 'applicant_phone',
        'applicant_address', 'applicant_state', 'metadata', 'notes',
    ], ['org_company_id', 'user_id', 'org_customer_id', 'assigned_to'], function (Blueprint $t) {
        $t->string('purpose')->default('referral');
        $t->decimal('commission_amount', 10, 2)->default(0);
        $t->string('commission_status')->default('not_applicable');
        $t->date('seller_payout_date')->nullable();
        $t->date('applicant_dob')->nullable();
        $t->timestamp('won_at')->nullable();
        $t->timestamp('applicant_consent_at')->nullable();
    });

    [$this->ana, $this->luis] = User::withoutEvents(fn () => [
        User::forceCreate(['name' => 'Ana', 'email' => 'ana@cliente.test']),
        User::forceCreate(['name' => 'Luis', 'email' => 'luis@cliente.test']),
    ]);
    [$this->company, $this->otherCompany] = array_map(function (string $name) {
        $company = (new OrgCompany)->forceFill(['name' => $name]);
        $company->save();

        return $company;
    }, ['YEL', 'Otra']);
    $this->url = "/api/v1/marketplace/{$this->company->uid}/insurance";
});

function insuranceForm(array $changes = []): array
{
    return [
        'purpose' => 'referral', 'insurance_type' => 'Seguro de Auto', 'applicant_name' => 'Eva Ruiz',
        'applicant_email' => 'eva@correo.test', 'applicant_phone' => '(305) 555-0100', 'applicant_dob' => '1990-05-10',
        'applicant_address' => '1 Main St', 'applicant_state' => 'FL', 'consent' => true, ...$changes,
    ];
}

function insuranceOf(User $user, OrgCompany $company, array $changes = []): OrgInsuranceApplication
{
    return OrgInsuranceApplication::create([
        ...insuranceForm(), 'org_company_id' => $company->id, 'user_id' => $user->id,
        'source' => 'marketplace', 'status' => 'Open', ...$changes,
    ])->refresh();
}

function ghlStatus(OrgInsuranceApplication $application, string $status, array $headers = [])
{
    return test()->postJson('/api/v1/webhooks/ghl/status-updates/insurances', [
        'customData' => ['insurance_uid' => $application->uid], 'status' => $status,
    ], $headers);
}

it('pide sesión', function () {
    $this->getJson($this->url)->assertUnauthorized();
    $this->getJson("{$this->url}/options")->assertUnauthorized();
    $this->getJson("{$this->url}/summary")->assertUnauthorized();
    $this->getJson("{$this->url}/ins_x")->assertUnauthorized();
    $this->postJson($this->url, insuranceForm())->assertUnauthorized();
});

it('entrega los tipos de seguro y la comisión vigente', function () {
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/options")->assertOk()
        ->assertJsonPath('data.commission', 60)
        ->assertJsonPath('data.types.0', ['value' => 'general', 'label' => 'Seguro general']);
});

it('registra un referido, crea su ficha y avisa al equipo', function () {
    Sanctum::actingAs($this->ana);

    $this->postJson($this->url, insuranceForm())->assertCreated()
        ->assertJsonPath('data.purpose', 'referral')
        ->assertJsonPath('data.status', 'Open')
        ->assertJsonPath('data.type', 'Seguro de auto')
        ->assertJsonPath('data.commission', null);

    $application = OrgInsuranceApplication::sole();
    expect($application->source)->toBe('marketplace')
        ->and($application->user_id)->toBe($this->ana->id)
        ->and($application->customer->email)->toBe('eva@correo.test')
        ->and($application->customer->user_id)->toBeNull()
        ->and($application->applicant_dob->toDateString())->toBe('1990-05-10')
        ->and($application->applicant_address)->toBe('1 Main St')
        ->and($application->applicant_consent_at)->not->toBeNull();
    Queue::assertPushed(ProcessModuleAutomations::class, fn ($job) => $job->moduleName === 'insurances' && $job->eventName === 'created');
});

it('usa el correo y la ficha de la cuenta en una solicitud propia', function () {
    $own = OrgCustomer::create(['org_company_id' => $this->company->id, 'user_id' => $this->ana->id, 'email' => 'ana@cliente.test']);
    Sanctum::actingAs($this->ana);

    $this->postJson($this->url, insuranceForm(['purpose' => 'self', 'applicant_email' => 'luis@cliente.test', 'consent' => null]))
        ->assertCreated()->assertJsonPath('data.applicant_email', 'ana@cliente.test');

    expect(OrgInsuranceApplication::sole()->org_customer_id)->toBe($own->id);
});

it('trata como propia la solicitud de quien se refiere a sí mismo', function (array $changes) {
    $this->ana->profile()->create(['phone' => '+1 786 555 0111']);
    Sanctum::actingAs($this->ana);

    $this->postJson($this->url, insuranceForm($changes))->assertCreated()->assertJsonPath('data.purpose', 'self');
})->with([
    'mismo correo' => [['applicant_email' => 'ANA@cliente.test']],
    'mismo teléfono' => [['applicant_phone' => '(786) 555-0111']],
]);

it('rechaza datos inválidos', function (string $field, mixed $value) {
    Sanctum::actingAs($this->ana);

    $this->postJson($this->url, insuranceForm([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(OrgInsuranceApplication::count())->toBe(0);
})->with([
    ['purpose', 'otro'], ['insurance_type', 'Seguro de Luna'], ['applicant_email', null], ['applicant_phone', 'abc'],
    ['applicant_dob', '2999-01-01'], ['applicant_dob', '10/05/1990'], ['applicant_state', 'XX'], ['applicant_name', ''],
    ['consent', false], ['consent', null],
]);

it('no permite enviar datos internos', function () {
    Sanctum::actingAs($this->ana);

    $this->postJson($this->url, insuranceForm([
        'status' => 'Won', 'commission_amount' => 900, 'commission_status' => 'paid', 'user_id' => $this->luis->id,
    ]))->assertCreated();

    $application = OrgInsuranceApplication::sole();
    expect($application->status)->toBe('Open')
        ->and($application->commission_status)->toBe('not_applicable')
        ->and((float) $application->commission_amount)->toBe(0.0)
        ->and($application->user_id)->toBe($this->ana->id);
});

it('lista solo las solicitudes de la persona y las filtra', function () {
    $referral = insuranceOf($this->ana, $this->company, ['notes' => 'interna']);
    $self = insuranceOf($this->ana, $this->company, ['purpose' => 'self']);
    insuranceOf($this->luis, $this->company);
    insuranceOf($this->ana, $this->otherCompany);
    Sanctum::actingAs($this->ana);

    $this->getJson($this->url)->assertOk()->assertJsonCount(2, 'data')->assertJsonMissing(['notes' => 'interna']);
    $this->getJson("{$this->url}?purpose=self")->assertJsonCount(1, 'data')->assertJsonPath('data.0.uid', $self->uid);
    $this->getJson("{$this->url}?purpose=referral")->assertJsonCount(1, 'data')->assertJsonPath('data.0.uid', $referral->uid);
    $this->getJson("{$this->url}?purpose=otro")->assertUnprocessable();
});

it('resume las ganancias solo de sus referidos', function () {
    insuranceOf($this->ana, $this->company);
    insuranceOf($this->ana, $this->company)->update(['status' => 'Won']);
    insuranceOf($this->ana, $this->company)->update(['status' => 'Won', 'commission_amount' => 75, 'commission_status' => 'paid']);
    insuranceOf($this->ana, $this->company)->update(['status' => 'Lost']);
    insuranceOf($this->ana, $this->company)->delete();
    insuranceOf($this->ana, $this->company, ['purpose' => 'self'])->update(['status' => 'Won']);
    insuranceOf($this->luis, $this->company)->update(['status' => 'Won']);
    insuranceOf($this->ana, $this->otherCompany)->update(['status' => 'Won']);
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/summary")->assertOk()->assertExactJson(['data' => [
        'total' => 4, 'in_progress' => 1, 'approved' => 2, 'closed' => 1, 'commission_pending' => 60, 'commission_paid' => 75,
    ]]);
});

it('entrega el resumen en cero a quien no ha referido', function () {
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/summary")->assertOk()->assertJsonPath('data.total', 0)->assertJsonPath('data.commission_pending', 0);
});

it('no abre la solicitud de otra persona', function () {
    $mine = insuranceOf($this->ana, $this->company);
    $other = insuranceOf($this->luis, $this->company);
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/{$mine->uid}")->assertOk()->assertJsonPath('data.uid', $mine->uid);
    $this->getJson("{$this->url}/{$other->uid}")->assertNotFound();
});

it('deja la comisión pendiente al ganarse un referido', function () {
    $application = insuranceOf($this->ana, $this->company);
    // El dashboard envía el estatus junto con los campos de comisión.
    $application->update(['status' => 'Won', 'commission_amount' => 0, 'commission_status' => 'not_applicable']);

    expect($application->fresh())->commission_status->toBe('pending')->commission_amount->toBe('60.00')->won_at->not->toBeNull();
});

it('respeta el monto y el pago que registró el equipo', function () {
    $custom = insuranceOf($this->ana, $this->company);
    $custom->update(['status' => 'Won', 'commission_amount' => 75]);
    $paid = insuranceOf($this->ana, $this->company);
    $paid->update(['status' => 'Won', 'commission_amount' => 60, 'commission_status' => 'paid']);
    $paid->update(['status' => 'Lost']);

    expect($custom->fresh()->commission_amount)->toBe('75.00')->and($paid->fresh()->commission_status)->toBe('paid');
});

it('retira la comisión sin pagar si deja de estar ganada', function () {
    $application = insuranceOf($this->ana, $this->company);
    $application->update(['status' => 'Won']);
    $application->update(['status' => 'Lost']);

    expect($application->fresh())->commission_status->toBe('not_applicable')->commission_amount->toBe('0.00');
});

it('no calcula comisión en solicitudes propias ni de otras plataformas', function (array $changes) {
    $application = insuranceOf($this->ana, $this->company, $changes);
    $application->update(['status' => 'Won']);

    expect($application->fresh())->commission_status->toBe('not_applicable')->commission_amount->toBe('0.00');
})->with(['propia' => [['purpose' => 'self']], 'YEL Pro o Investor' => [['source' => null]]]);

it('exige la clave de GoHighLevel en las solicitudes de la tienda', function () {
    $application = insuranceOf($this->ana, $this->company);

    ghlStatus($application, 'won')->assertForbidden();
    ghlStatus($application, 'won', ['X-Webhook-Secret' => 'otra'])->assertForbidden();
    config(['services.ghl.status_webhook_secret' => null]);
    ghlStatus($application, 'won', ['X-Webhook-Secret' => ''])->assertForbidden();

    expect($application->fresh()->status)->toBe('Open');
});

it('gana la comisión y avisa con el correo de la tienda desde GoHighLevel', function () {
    $application = insuranceOf($this->ana, $this->company);
    ghlStatus($application, 'won', ['X-Webhook-Secret' => 'clave-de-prueba'])->assertOk();

    expect($application->fresh())->status->toBe('Won')->commission_status->toBe('pending')->won_at->not->toBeNull();
    Mail::assertQueued(InsuranceStatusUpdatedMail::class, function ($mail) {
        $html = $mail->render();

        return $mail->envelope()->subject === 'Actualización de tu solicitud de seguro'
            && str_contains($html, 'Aprobado') && str_contains($html, '$60.00') && ! str_contains($html, 'Yel Pro');
    });
});

it('mantiene igual a YEL Pro e Investor desde GoHighLevel', function () {
    $application = insuranceOf($this->ana, $this->company, ['source' => null]);
    ghlStatus($application, 'won')->assertOk();

    expect($application->fresh())->status->toBe('Won')->commission_status->toBe('not_applicable')->won_at->toBeNull();
    Mail::assertQueued(InsuranceStatusUpdatedMail::class, fn ($mail) => $mail->content()->view === 'emails.insurance.status_updated');
});
