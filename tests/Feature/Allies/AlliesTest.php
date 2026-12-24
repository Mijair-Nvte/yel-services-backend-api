<?php

use App\Mail\Allies\AllyRequestReceivedMail;
use App\Mail\Allies\TeamAllyRequestMail;
use App\Models\OrgAlly;
use App\Models\OrgAllyRequest;
use App\Models\OrgCompany;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false, 'app.dashboard_url' => 'https://panel.test']);
    Mail::fake();
    Storage::fake(OrgAlly::LOGO_DISK);
    $this->travelTo('2026-12-23 12:00:00');

    Schema::create('users', function (Blueprint $t) {
        $t->id();
        $t->string('name');
        $t->string('email');
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('org_companies', function (Blueprint $t) {
        $t->id();
        $t->string('uid')->nullable();
        $t->string('name');
        $t->foreignId('owner_id')->nullable();
        $t->boolean('is_active')->default(true);
        $t->timestamps();
        $t->softDeletes();
    });
    Schema::create('org_company_users', function (Blueprint $t) {
        $t->id();
        $t->foreignId('org_company_id');
        $t->foreignId('user_id');
        $t->boolean('is_active')->default(true);
        $t->timestamps();
        $t->softDeletes();
    });
    foreach (['2026_04_20_163411_create_permission_tables', '2026_12_23_100000_create_org_allies_tables', '2026_12_23_100001_add_ally_permissions'] as $file) {
        (require database_path("migrations/{$file}.php"))->up();
    }

    [$this->owner, $this->manager, $this->viewer, $this->member] = User::withoutEvents(fn () => array_map(
        fn (string $name) => User::forceCreate(['name' => $name, 'email' => strtolower($name).'@equipo.test']),
        ['Olga', 'Marco', 'Vera', 'Memo'],
    ));
    [$this->company, $this->other] = array_map(function (string $name) {
        $company = (new OrgCompany)->forceFill(['name' => $name, 'owner_id' => $this->owner->id, 'is_active' => true]);
        $company->save();

        return $company;
    }, ['YEL', 'Otra']);
    foreach ([$this->manager, $this->viewer, $this->member] as $user) {
        DB::table('org_company_users')->insert(['org_company_id' => $this->company->id, 'user_id' => $user->id]);
    }
    setPermissionsTeamId($this->company->id);
    $this->manager->givePermissionTo(['view_allies', 'manage_allies']);
    $this->viewer->givePermissionTo('view_allies');

    $this->form = fn (array $changes = []) => [
        'name' => 'Contadores del Sur LLC', 'topic' => 'Impuestos', 'summary' => 'Ayuda con impuestos.', 'keywords' => 'taxes',
        'disclosure' => 'Compartimos tus datos con Contadores del Sur LLC.', 'terms' => 'Términos uno.', 'is_active' => true,
        'notification_emails' => ['socia@aliado.test'], 'recipient_ids' => [$this->viewer->id],
        'services' => [
            ['name' => 'Impuestos personales', 'description' => null, 'is_active' => true],
            ['name' => 'Sales tax', 'description' => null, 'is_active' => false],
        ],
        ...$changes,
    ];
    $this->admin = "/api/v1/org-companies/{$this->company->uid}";
    $this->store = "/api/v1/marketplace/{$this->company->uid}/allies";

    /** Crea el aliado desde la API y vuelve a quedar sin sesión, como un cliente. */
    $this->createAlly = function (array $changes = []) {
        Sanctum::actingAs($this->manager);
        $this->postJson("{$this->admin}/allies", ($this->form)($changes))->assertCreated();
        $this->app['auth']->forgetGuards();

        return OrgAlly::latest('id')->first();
    };
    $this->contact = fn (OrgAlly $ally, array $changes = []) => [
        'service_uid' => $ally->services()->first()->uid, 'name' => 'Rosa Díaz', 'email' => 'Rosa@Cliente.test',
        'phone' => '(214) 555-0100', 'state' => 'TX', 'terms_version' => $ally->terms_version, 'terms' => true, ...$changes,
    ];
});

it('muestra en la tienda solo lo publicado y sin datos internos', function () {
    $ally = ($this->createAlly)();
    ($this->createAlly)(['name' => 'Oculto LLC', 'is_active' => false]);
    ($this->createAlly)(['name' => 'Vacío LLC', 'services' => [['name' => 'Uno', 'is_active' => false]]]);

    $response = $this->getJson($this->store)->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'impuestos')
        ->assertJsonPath('data.0.name', 'Contadores del Sur LLC')
        ->assertJsonCount(1, 'data.0.services');
    expect($response->getContent())->not->toContain('socia@aliado.test')->not->toContain('vera@equipo.test');

    $this->getJson("/api/v1/marketplace/{$this->other->uid}/allies")->assertOk()->assertJsonCount(0, 'data');
    expect($ally->slug)->toBe('impuestos')
        ->and(OrgAlly::pluck('slug')->all())->toBe(['impuestos', 'impuestos-2', 'impuestos-3']);
});

it('guarda la solicitud con la prueba de lo que aceptó', function () {
    $ally = ($this->createAlly)();
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally))->assertCreated();

    // Cambiar los términos después no altera lo que la persona aceptó.
    $ally->update(['terms' => 'Términos dos.']);
    $request = OrgAllyRequest::sole();
    expect($request->accepted_terms)->toBe('Términos uno.')
        ->and($request->accepted_disclosure)->toBe('Compartimos tus datos con Contadores del Sur LLC.')
        ->and($request->terms_version)->toBe(1)
        ->and($request->terms_accepted_at->toDateTimeString())->toBe('2026-12-23 12:00:00')
        ->and($request->email)->toBe('rosa@cliente.test')
        ->and($request->status->value)->toBe('new')
        ->and($ally->fresh()->terms_version)->toBe(2);
});

it('avisa por separado al aliado y al equipo autorizado', function () {
    $ally = ($this->createAlly)();
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally))->assertCreated();

    Mail::assertQueued(AllyRequestReceivedMail::class, function ($mail) {
        $html = $mail->render();

        return $mail->hasTo('socia@aliado.test') && ! $mail->hasTo('vera@equipo.test')
            && str_contains($html, 'Rosa Díaz') && str_contains($html, '(214) 555-0100');
    });
    Mail::assertQueued(TeamAllyRequestMail::class, function ($mail) {
        $html = $mail->render();

        return $mail->hasTo('vera@equipo.test') && ! $mail->hasTo('socia@aliado.test')
            && str_contains($html, "https://panel.test/dashboard/{$this->company->uid}/allies")
            && ! str_contains($html, 'Rosa') && ! str_contains($html, '555-0100') && ! str_contains($html, 'rosa@');
    });
    Mail::assertQueuedCount(2);
});

it('no avisa a quien perdió el permiso y funciona sin correos', function () {
    $ally = ($this->createAlly)();
    setPermissionsTeamId($this->company->id);
    $this->viewer->revokePermissionTo('view_allies');
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally))->assertCreated();
    Mail::assertNotQueued(TeamAllyRequestMail::class);
    Mail::assertQueuedCount(1);

    $silent = ($this->createAlly)(['name' => 'Sin correos LLC', 'notification_emails' => [], 'recipient_ids' => []]);
    $this->postJson("{$this->store}/{$silent->uid}/requests", ($this->contact)($silent))->assertCreated();
    Mail::assertQueuedCount(1);
    expect(OrgAllyRequest::count())->toBe(2);
});

it('rechaza solicitudes sin aceptación, con términos viejos o con datos que no son de contacto', function (array $changes, string $field) {
    $ally = ($this->createAlly)();
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally, $changes))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    expect(OrgAllyRequest::count())->toBe(0);
    Mail::assertNothingQueued();
})->with([
    'sin aceptar' => [['terms' => false], 'terms'],
    'versión vieja' => [['terms_version' => 0], 'terms_version'],
    'Seguro Social en el nombre' => [['name' => 'Rosa 123-45-6789'], 'name'],
    'Seguro Social en el teléfono' => [['phone' => '123-45-6789'], 'phone'],
    'servicio inexistente' => [['service_uid' => 'als_x'], 'service_uid'],
    'estado inexistente' => [['state' => 'ZZ'], 'state'],
    'correo inválido' => [['email' => 'rosa'], 'email'],
]);

it('no acepta servicios ocultos ni aliados apagados o de otra empresa', function () {
    $ally = ($this->createAlly)();
    $hidden = $ally->services()->where('is_active', false)->first()->uid;
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally, ['service_uid' => $hidden]))->assertUnprocessable();
    $this->postJson("/api/v1/marketplace/{$this->other->uid}/allies/{$ally->uid}/requests", ($this->contact)($ally))->assertNotFound();
    $ally->update(['is_active' => false]);
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally))->assertNotFound();
});

it('dos envíos seguidos cuentan como una solicitud', function () {
    $ally = ($this->createAlly)();
    $send = fn () => $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally))->assertCreated();
    $send();
    $send();
    expect(OrgAllyRequest::count())->toBe(1);
    Mail::assertQueued(AllyRequestReceivedMail::class, 1);

    $this->travel(11)->minutes();
    $send();
    expect(OrgAllyRequest::count())->toBe(2);
});

it('pide permisos: ver con view_allies, cambiar con manage_allies', function () {
    $ally = ($this->createAlly)();
    $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally))->assertCreated();
    $request = OrgAllyRequest::sole();
    $read = fn () => [$this->getJson("{$this->admin}/allies"), $this->getJson("{$this->admin}/ally-requests")];
    $write = fn () => [
        $this->getJson("{$this->admin}/allies/recipients"),
        $this->postJson("{$this->admin}/allies", ($this->form)()),
        $this->putJson("{$this->admin}/allies/{$ally->uid}", ($this->form)()),
        $this->postJson("{$this->admin}/allies/{$ally->uid}/logo"),
        $this->deleteJson("{$this->admin}/allies/{$ally->uid}/logo"),
        $this->patchJson("{$this->admin}/ally-requests/{$request->uid}", ['status' => 'contacted']),
    ];

    foreach ([...$read(), ...$write()] as $response) {
        $response->assertUnauthorized();
    }
    Sanctum::actingAs($this->member);
    foreach ([...$read(), ...$write()] as $response) {
        $response->assertForbidden();
    }
    Sanctum::actingAs($this->viewer);
    foreach ($read() as $response) {
        $response->assertOk();
    }
    foreach ($write() as $response) {
        $response->assertForbidden();
    }
    Sanctum::actingAs($this->owner);
    foreach ($read() as $response) {
        $response->assertOk();
    }
});

it('edita sin perder servicios ni cambiar la dirección', function () {
    $ally = ($this->createAlly)();
    $first = $ally->services()->first();
    Sanctum::actingAs($this->manager);

    $this->putJson("{$this->admin}/allies/{$ally->uid}", ($this->form)([
        'topic' => 'Taxes',
        'services' => [
            ['name' => 'Renovación de ITIN', 'is_active' => true],
            ['uid' => $first->uid, 'name' => 'Impuestos de personas', 'is_active' => true],
        ],
    ]))->assertOk()
        ->assertJsonPath('data.slug', 'impuestos')
        ->assertJsonPath('data.terms_version', 1)
        ->assertJsonPath('data.services.0.name', 'Renovación de ITIN')
        ->assertJsonPath('data.services.1.uid', $first->uid)
        ->assertJsonCount(2, 'data.services');

    $this->putJson("{$this->admin}/allies/{$ally->uid}", ($this->form)(['disclosure' => 'Otro aviso.']))
        ->assertOk()->assertJsonPath('data.terms_version', 2);
});

it('no permite presentarlo como YEL Taxes ni avisar a quien no tiene permiso', function () {
    Sanctum::actingAs($this->manager);
    foreach (['YEL Taxes', 'yel-tax', 'Yel Impuestos'] as $topic) {
        $this->postJson("{$this->admin}/allies", ($this->form)(['topic' => $topic]))->assertJsonValidationErrors('topic');
    }
    $this->postJson("{$this->admin}/allies", ($this->form)(['recipient_ids' => [$this->member->id]]))->assertJsonValidationErrors('recipient_ids');

    $this->getJson("{$this->admin}/allies/recipients")->assertOk()
        ->assertJsonPath('data.*.name', ['Marco', 'Olga', 'Vera']);
});

it('filtra, cuenta y da seguimiento a las solicitudes', function () {
    $ally = ($this->createAlly)();
    foreach (['Rosa', 'Beto'] as $name) {
        $this->postJson("{$this->store}/{$ally->uid}/requests", ($this->contact)($ally, ['name' => $name, 'email' => "{$name}@cliente.test"]))->assertCreated();
    }
    Sanctum::actingAs($this->manager);
    $rosa = OrgAllyRequest::where('name', 'Rosa')->sole();
    $this->patchJson("{$this->admin}/ally-requests/{$rosa->uid}", ['status' => 'contacted', 'notes' => 'Le llamaron.'])
        ->assertOk()->assertJsonPath('data.status', 'contacted');
    $this->patchJson("{$this->admin}/ally-requests/{$rosa->uid}", ['status' => 'otro'])->assertUnprocessable();

    $this->getJson("{$this->admin}/ally-requests?status=contacted")->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.notes', 'Le llamaron.')
        ->assertJsonPath('counts.all', 2)->assertJsonPath('counts.new', 1)->assertJsonPath('counts.contacted', 1);
    $this->getJson("{$this->admin}/ally-requests?search=beto&ally={$ally->uid}")->assertJsonCount(1, 'data')->assertJsonPath('counts.all', 1);

    $this->patchJson("/api/v1/org-companies/{$this->other->uid}/ally-requests/{$rosa->uid}", ['status' => 'new'])->assertForbidden();
});

it('cambia y quita el logo', function () {
    $ally = ($this->createAlly)();
    Sanctum::actingAs($this->manager);
    $upload = fn () => $this->post("{$this->admin}/allies/{$ally->uid}/logo", ['logo' => UploadedFile::fake()->image('logo.png')], ['Accept' => 'application/json'])->assertOk();
    $upload();
    $first = $ally->fresh()->logo;
    Storage::disk(OrgAlly::LOGO_DISK)->assertExists($first);
    $upload();
    Storage::disk(OrgAlly::LOGO_DISK)->assertMissing($first);

    $this->deleteJson("{$this->admin}/allies/{$ally->uid}/logo")->assertOk()->assertJsonPath('data.logo_url', null);
    expect(Storage::disk(OrgAlly::LOGO_DISK)->allFiles())->toBe([]);
});

it('da acceso a los administradores y no a los miembros', function () {
    [$admin, $member] = [Role::create(['name' => 'admin', 'guard_name' => 'web']), Role::create(['name' => 'member', 'guard_name' => 'web'])];
    DB::table('roles')->update(['org_company_id' => null]); // En producción los roles son globales.
    $migration = require database_path('migrations/2026_12_24_100000_grant_ally_permissions_to_admin_role.php');
    $migration->up();
    $migration->up();

    setPermissionsTeamId($this->company->id);
    DB::table('model_has_roles')->insert(['role_id' => $admin->id, 'model_type' => User::class, 'model_id' => $this->member->id, 'org_company_id' => $this->company->id]);
    Sanctum::actingAs($this->member->fresh());
    $this->getJson("{$this->admin}/ally-requests")->assertOk();
    $this->postJson("{$this->admin}/allies", ($this->form)())->assertCreated();

    expect($member->fresh()->permissions)->toBeEmpty();
    $migration->down();
    expect($admin->fresh()->permissions)->toBeEmpty();
});
