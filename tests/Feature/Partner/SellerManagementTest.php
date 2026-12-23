<?php

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false]);
    $this->travelTo('2026-12-20 12:00:00');

    $table = function (string $name, Closure $columns) {
        Schema::create($name, function (Blueprint $t) use ($columns) {
            $t->id();
            $columns($t);
            $t->timestamps();
            $t->softDeletes();
        });
    };
    $table('users', function (Blueprint $t) {
        $t->string('name');
        $t->string('email');
        $t->string('password')->nullable();
    });
    $table('org_companies', function (Blueprint $t) {
        $t->string('uid')->nullable();
        $t->string('name');
        $t->foreignId('owner_id')->nullable();
        $t->boolean('is_active')->default(true);
    });
    $table('org_company_users', function (Blueprint $t) {
        $t->foreignId('org_company_id');
        $t->foreignId('user_id');
        $t->boolean('is_active')->default(true);
    });
    $table('org_seller_types', function (Blueprint $t) {
        $t->foreignId('org_company_id');
        $t->string('name');
        $t->string('slug');
    });
    $table('org_partner_tiers', function (Blueprint $t) {
        $t->string('uid')->nullable();
        $t->foreignId('org_company_id');
        $t->foreignId('org_seller_type_id');
        $t->string('name');
        $t->decimal('min_sales_volume', 12, 2);
        $t->decimal('commission_percentage', 5, 2);
        $t->boolean('is_active')->default(true);
    });
    $table('org_company_partners', function (Blueprint $t) {
        $t->foreignId('org_company_id');
        $t->foreignId('user_id');
        $t->foreignId('org_seller_type_id')->nullable();
        $t->foreignId('org_partner_tier_id')->nullable();
        $t->string('referral_code')->nullable();
        $t->string('tax_form_type')->nullable();
        $t->json('tax_form_data')->nullable();
        $t->string('status')->default('pending');
        $t->decimal('lifetime_sales_volume', 12, 2)->default(0);
        $t->unique(['org_company_id', 'user_id']);
    });
    $table('org_sales', function (Blueprint $t) {
        $t->foreignId('org_company_id');
        $t->foreignId('org_service_id')->nullable();
        $t->foreignId('seller_id')->nullable();
        $t->decimal('total_amount', 10, 2);
        $t->string('payment_status');
        $t->timestamp('paid_at')->nullable();
        $t->decimal('commission_amount', 10, 2)->default(0);
        $t->string('commission_status')->default('not_applicable');
    });
    foreach (['2026_04_20_163411_create_permission_tables', '2026_12_22_130000_add_referral_program_columns', '2026_12_22_150000_add_seller_type_changed_at_to_org_company_partners'] as $file) {
        (require database_path("migrations/{$file}.php"))->up();
    }

    [$this->owner, $this->manager, $this->viewer, $this->member, $this->ana] = User::withoutEvents(fn () => array_map(
        fn (string $name) => User::forceCreate(['name' => $name, 'email' => strtolower($name).'@correo.test']),
        ['Olga', 'Marco', 'Vera', 'Memo', 'Ana'],
    ));
    $newCompany = function (string $name, ?User $owner) {
        $company = (new OrgCompany)->forceFill(['name' => $name, 'owner_id' => $owner?->id, 'is_active' => true]);
        $company->save();

        return $company;
    };
    $this->company = $newCompany('YEL', $this->owner);
    $this->other = $newCompany('Otra', null);
    foreach ([$this->manager, $this->viewer, $this->member] as $user) {
        DB::table('org_company_users')->insert(['org_company_id' => $this->company->id, 'user_id' => $user->id]);
    }

    setPermissionsTeamId($this->company->id);
    Role::create(['name' => 'partner', 'guard_name' => 'web', config('permission.column_names.team_foreign_key') => $this->company->id]);
    foreach (['view_sales', 'manage_sales'] as $permission) {
        Permission::create(['name' => $permission, 'guard_name' => 'web']);
    }
    $this->manager->givePermissionTo(['view_sales', 'manage_sales']);
    $this->viewer->givePermissionTo('view_sales');

    foreach (['external' => [12, 15], 'internal' => [8, 10]] as $slug => $percentages) {
        $this->types[$slug] = DB::table('org_seller_types')->insertGetId(['org_company_id' => $this->company->id, 'name' => $slug, 'slug' => $slug]);
        foreach ([0, 5001] as $i => $min) {
            $this->tiers[$slug][] = DB::table('org_partner_tiers')->insertGetId([
                'org_company_id' => $this->company->id, 'org_seller_type_id' => $this->types[$slug],
                'name' => 'Nivel '.($i + 1), 'min_sales_volume' => $min, 'commission_percentage' => $percentages[$i],
            ]);
        }
    }

    $this->newSeller = fn (User $user, array $changes = []) => OrgCompanyPartner::create([
        'org_company_id' => $this->company->id, 'user_id' => $user->id, 'org_seller_type_id' => $this->types['external'],
        'org_partner_tier_id' => $this->tiers['external'][0], 'referral_code' => strtoupper($user->name).'-1', 'status' => 'approved', ...$changes,
    ]);
    $this->url = "/api/v1/org-companies/{$this->company->uid}/partners";
    Sanctum::actingAs($this->manager);
});

it('pide sesión y permisos', function () {
    $seller = ($this->newSeller)($this->ana);
    $changes = fn () => [
        $this->getJson("{$this->url}/candidates"),
        $this->getJson("{$this->url}/{$seller->id}"),
        $this->postJson("{$this->url}/internal", ['user_id' => $this->member->id]),
        $this->patchJson("{$this->url}/{$seller->id}", ['type' => 'internal']),
        $this->postJson("{$this->url}/{$seller->id}/approve"),
        $this->postJson("{$this->url}/{$seller->id}/reject"),
    ];

    Sanctum::actingAs($this->member);
    $this->getJson($this->url)->assertForbidden();
    array_map(fn ($response) => $response->assertForbidden(), $changes());

    Sanctum::actingAs($this->viewer);
    $this->getJson($this->url)->assertOk();
    array_map(fn ($response) => $response->assertForbidden(), $changes());

    Sanctum::actingAs($this->owner);
    $this->getJson("{$this->url}/{$seller->id}")->assertOk();

    expect($seller->fresh()->typeSlug())->toBe('external');
});

it('rechaza a quien no tiene sesión', function () {
    $this->app['auth']->forgetGuards();
    $this->getJson($this->url)->assertUnauthorized();
});

it('lista los vendedores con su nivel y ganancias, sin datos fiscales', function () {
    ($this->newSeller)($this->ana, ['tax_form_type' => 'w9', 'tax_form_data' => ['tax_id' => '000-00-0000']]);
    $sale = ['org_company_id' => $this->company->id, 'org_service_id' => 1, 'seller_id' => $this->ana->id, 'payment_status' => 'paid', 'commission_status' => 'pending'];
    DB::table('org_sales')->insert([
        [...$sale, 'total_amount' => 6000, 'commission_amount' => 900, 'paid_at' => now()],
        [...$sale, 'total_amount' => 1000, 'commission_amount' => 120, 'paid_at' => now()->subMonth()],
    ]);

    $response = $this->getJson($this->url)->assertOk()
        ->assertJsonPath('data.0.user.name', 'Ana')
        ->assertJsonPath('data.0.type', 'external')
        ->assertJsonPath('data.0.performance.month_volume', 6000)
        ->assertJsonPath('data.0.performance.tier.percentage', 15)
        ->assertJsonPath('data.0.performance.earnings.projected', 900)
        ->assertJsonPath('data.0.performance.earnings.confirmed', 120);

    expect($response->getContent())->not->toContain('000-00-0000');
    $this->getJson("{$this->url}/".OrgCompanyPartner::sole()->id)->assertJsonPath('data.tax_form.tax_id', '000-00-0000');
});

it('filtra por tipo, estado y texto, y cuenta cada grupo', function () {
    ($this->newSeller)($this->ana);
    ($this->newSeller)($this->member, ['org_seller_type_id' => $this->types['internal']]);
    ($this->newSeller)($this->viewer, ['org_seller_type_id' => null, 'status' => 'suspended']);
    $names = fn (string $query) => $this->getJson("{$this->url}?{$query}")->assertOk()->collect('data')->pluck('user.name')->sort()->values()->all();

    expect($names('type=internal'))->toBe(['Memo'])
        ->and($names('type=external'))->toBe(['Ana', 'Vera'])
        ->and($names('status=suspended'))->toBe(['Vera'])
        ->and($names('search=ana@'))->toBe(['Ana'])
        ->and($names('search=memo-1'))->toBe(['Memo']);
    $this->getJson("{$this->url}?per_page=1")
        ->assertJsonPath('meta.last_page', 3)
        ->assertJsonPath('counts', ['all' => 3, 'internal' => 1, 'external' => 2, 'suspended' => 1, 'pending' => 0]);
    $this->getJson("{$this->url}?type=otro")->assertUnprocessable();
});

it('asigna como interno a un miembro del equipo', function () {
    $this->postJson("{$this->url}/internal", ['user_id' => $this->member->id])->assertCreated()
        ->assertJsonPath('data.type', 'internal')
        ->assertJsonPath('data.status', 'approved');

    expect(OrgCompanyPartner::sole())
        ->referral_code->not->toBeEmpty()
        ->org_partner_tier_id->toBe($this->tiers['internal'][0]);
});

it('no asigna a alguien ajeno al equipo', function () {
    $this->postJson("{$this->url}/internal", ['user_id' => $this->ana->id])->assertJsonValidationErrors('user_id');
    expect(OrgCompanyPartner::count())->toBe(0);
});

it('al asignar a quien ya era externo lo convierte sin cambiar su código', function () {
    ($this->newSeller)($this->ana, ['lifetime_sales_volume' => 9000]);

    $this->postJson("{$this->url}/internal", ['user_id' => $this->ana->id])->assertCreated();

    expect(OrgCompanyPartner::sole())
        ->referral_code->toBe('ANA-1')
        ->typeSlug()->toBe('internal')
        ->org_partner_tier_id->toBe($this->tiers['internal'][1])
        ->seller_type_changed_at->not->toBeNull();
});

it('cambia el tipo en los dos sentidos y repetirlo no hace nada', function () {
    $seller = ($this->newSeller)($this->ana);
    $change = fn (string $type) => $this->patchJson("{$this->url}/{$seller->id}", ['type' => $type])->assertOk()->assertJsonPath('data.type', $type);

    $change('external');
    expect($seller->fresh()->seller_type_changed_at)->toBeNull();
    $change('internal');
    $change('external');
    expect($seller->fresh()->org_partner_tier_id)->toBe($this->tiers['external'][0]);
});

it('suspende y reactiva conservando el código', function () {
    $seller = ($this->newSeller)($this->ana);

    $this->patchJson("{$this->url}/{$seller->id}", ['status' => 'suspended'])->assertOk()->assertJsonPath('data.status', 'suspended');
    $this->postJson("{$this->url}/internal", ['user_id' => $this->ana->id])->assertJsonValidationErrors('seller_type');
    $this->patchJson("{$this->url}/{$seller->id}", ['status' => 'approved'])->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.referral_code', 'ANA-1');
});

it('aprueba o rechaza solicitudes, y no rechaza a un vendedor activo', function () {
    $pending = ($this->newSeller)($this->ana, ['status' => 'pending', 'referral_code' => null]);
    $active = ($this->newSeller)($this->member);

    $this->postJson("{$this->url}/{$active->id}/reject")->assertJsonValidationErrors('status');
    $this->patchJson("{$this->url}/{$pending->id}", ['status' => 'suspended'])->assertJsonValidationErrors('status');
    $this->postJson("{$this->url}/{$pending->id}/reject")->assertOk()->assertJsonPath('data.status', 'rejected');
    $this->postJson("{$this->url}/{$pending->id}/approve")->assertOk();
    expect($pending->fresh()->referral_code)->not->toBeEmpty();
});

it('valida el cambio y no toca vendedores de otra empresa', function () {
    $seller = ($this->newSeller)($this->ana);
    $foreign = ($this->newSeller)($this->member, ['org_company_id' => $this->other->id]);

    $this->patchJson("{$this->url}/{$seller->id}", [])->assertUnprocessable();
    $this->patchJson("{$this->url}/{$seller->id}", ['type' => 'internal', 'status' => 'approved'])->assertUnprocessable();
    $this->patchJson("{$this->url}/{$seller->id}", ['status' => 'rejected'])->assertUnprocessable();
    $this->patchJson("{$this->url}/{$foreign->id}", ['type' => 'internal'])->assertNotFound();
});

it('muestra al equipo y quién ya vende', function () {
    ($this->newSeller)($this->member, ['org_seller_type_id' => $this->types['internal']]);

    $this->getJson("{$this->url}/candidates")->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.user.name', 'Marco')
        ->assertJsonPath('data.0.seller', null)
        ->assertJsonPath('data.1.seller', ['type' => 'internal', 'status' => 'approved']);
});
