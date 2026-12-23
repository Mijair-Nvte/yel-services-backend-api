<?php

use App\Exports\SalesExport;
use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgCustomer;
use App\Models\OrgSale;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false]);
    $this->travelTo('2026-12-20 12:00:00');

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
    $table('org_companies', ['uid', 'name'], ['owner_id'], fn (Blueprint $t) => $t->boolean('is_active')->default(true));
    $table('org_company_users', [], ['org_company_id', 'user_id'], fn (Blueprint $t) => $t->boolean('is_active')->default(true));
    $table('org_services', ['uid', 'name'], ['org_company_id']);
    $table('org_customers', ['uid', 'contact_id', 'first_name', 'last_name', 'email', 'phone', 'metadata'], ['org_company_id', 'user_id']);
    $table('org_seller_types', ['name', 'slug'], ['org_company_id']);
    $table('org_partner_tiers', ['uid', 'name'], ['org_company_id', 'org_seller_type_id'], function (Blueprint $t) {
        $t->decimal('min_sales_volume', 12, 2);
        $t->decimal('commission_percentage', 5, 2);
        $t->boolean('is_active')->default(true);
    });
    $table('org_company_partners', ['referral_code', 'status'], ['org_company_id', 'user_id', 'org_seller_type_id', 'org_partner_tier_id']);
    $table('org_sales', [
        'uid', 'source_type', 'source_id', 'customer_origin', 'customer_state', 'product_name', 'payment_status',
    ], ['org_company_id', 'org_customer_id', 'org_service_id', 'seller_id'], function (Blueprint $t) {
        $t->decimal('total_amount', 10, 2);
        $t->timestamp('paid_at')->nullable();
        $t->decimal('commission_amount', 10, 2)->default(0);
        $t->string('commission_status')->default('not_applicable');
        $t->date('seller_payout_date')->nullable();
    });
    foreach (['2026_04_20_163411_create_permission_tables', '2026_12_22_130000_add_referral_program_columns', '2026_12_22_150000_add_seller_type_changed_at_to_org_company_partners', '2026_12_22_160000_add_commission_tracking_to_org_sales'] as $file) {
        (require database_path("migrations/{$file}.php"))->up();
    }

    [$this->manager, $this->viewer, $this->member, $this->ana, $this->luis, $this->eva] = User::withoutEvents(fn () => array_map(
        fn (string $name) => User::forceCreate(['name' => $name, 'email' => strtolower($name).'@correo.test']),
        ['Marco', 'Vera', 'Memo', 'Ana', 'Luis', 'Eva'],
    ));
    [$this->company, $this->other] = array_map(function (string $name) {
        $company = (new OrgCompany)->forceFill(['name' => $name, 'is_active' => true]);
        $company->save();

        return $company;
    }, ['YEL', 'Otra']);
    foreach ([$this->manager, $this->viewer, $this->member] as $user) {
        DB::table('org_company_users')->insert(['org_company_id' => $this->company->id, 'user_id' => $user->id]);
    }
    setPermissionsTeamId($this->company->id);
    foreach (['view_sales', 'manage_sales'] as $permission) {
        Permission::create(['name' => $permission, 'guard_name' => 'web']);
    }
    $this->manager->givePermissionTo(['view_sales', 'manage_sales']);
    $this->viewer->givePermissionTo('view_sales');

    foreach (['external' => [12, 15], 'internal' => [8, 10]] as $slug => $percentages) {
        $type = DB::table('org_seller_types')->insertGetId(['org_company_id' => $this->company->id, 'name' => $slug, 'slug' => $slug]);
        foreach ([0, 5001] as $i => $min) {
            DB::table('org_partner_tiers')->insert([
                'org_company_id' => $this->company->id, 'org_seller_type_id' => $type, 'name' => "Nivel {$i}",
                'min_sales_volume' => $min, 'commission_percentage' => $percentages[$i],
            ]);
        }
        OrgCompanyPartner::create([
            'org_company_id' => $this->company->id, 'user_id' => $slug === 'external' ? $this->ana->id : $this->luis->id,
            'org_seller_type_id' => $type, 'referral_code' => $slug, 'status' => 'approved',
        ]);
    }
    $this->llc = DB::table('org_services')->insertGetId(['org_company_id' => $this->company->id, 'name' => 'Crear LLC']);
    $this->customer = OrgCustomer::create([
        'org_company_id' => $this->company->id, 'user_id' => $this->eva->id,
        'first_name' => 'María José', 'last_name' => 'Pérez', 'email' => 'eva@correo.test', 'phone' => '5550001',
    ]);

    /** Por defecto: una LLC de $1,000 cobrada hoy en la tienda, sin vendedor. */
    $this->sale = fn (array $changes = []) => tap((new OrgSale)->forceFill([
        'org_company_id' => $this->company->id, 'org_customer_id' => $this->customer->id, 'org_service_id' => $this->llc,
        'source_type' => 'stripe_ecommerce', 'customer_origin' => 'Tienda Ya Estoy Listo', 'product_name' => 'Crear LLC',
        'total_amount' => 1000, 'payment_status' => 'paid', 'paid_at' => now(), ...$changes,
    ]))->save();
    $this->commission = fn (array $changes = []) => ($this->sale)([
        'seller_id' => $this->ana->id, 'commission_percentage' => 12, 'commission_amount' => 120,
        'commission_status' => 'pending', 'seller_payout_date' => '2027-01-15', ...$changes,
    ]);
    $this->form = fn (array $changes = []) => [
        'customer_name' => 'María José Pérez', 'customer_email' => 'eva@correo.test', 'customer_phone' => '5550001',
        'product_name' => 'Crear LLC', 'total_amount' => 1000, 'seller_id' => null, ...$changes,
    ];
    $this->url = "/api/v1/org-companies/{$this->company->uid}";
    Sanctum::actingAs($this->manager);
});

it('pide permisos: ver con view_sales, cambiar con manage_sales', function () {
    $sale = ($this->commission)();
    $read = fn () => array_map(fn (string $path) => $this->getJson("{$this->url}/{$path}"), [
        'sales', 'sales/summary', 'sales/options', 'commissions', 'commissions/summary', 'commissions/top-sellers',
    ]);
    $write = fn () => [
        $this->getJson("{$this->url}/sales/export"),
        $this->getJson("{$this->url}/sales/{$sale->id}/commission-preview?total_amount=1"),
        $this->putJson("{$this->url}/sales/{$sale->id}", ($this->form)()),
        $this->deleteJson("{$this->url}/sales/{$sale->id}"),
        $this->getJson("{$this->url}/commissions/export"),
        $this->patchJson("{$this->url}/commissions/{$sale->id}", ['status' => 'paid']),
        $this->postJson("{$this->url}/commissions/pay", ['sale_ids' => [$sale->id], 'paid_at' => '2026-12-20']),
        $this->postJson("{$this->url}/commissions/schedule", ['sale_ids' => [$sale->id], 'date' => '2027-01-20']),
    ];

    Sanctum::actingAs($this->member);
    foreach ([...$read(), ...$write()] as $response) {
        $response->assertForbidden();
    }
    Sanctum::actingAs($this->viewer);
    array_map(fn ($response) => $response->assertOk(), $read());
    array_map(fn ($response) => $response->assertForbidden(), $write());
    expect($sale->refresh()->commission_status)->toBe('pending');
});

it('no muestra ni cambia ventas de otra empresa', function () {
    $foreign = ($this->commission)(['org_company_id' => $this->other->id]);

    $this->getJson("{$this->url}/sales")->assertJsonCount(0, 'data');
    $this->getJson("{$this->url}/commissions")->assertJsonCount(0, 'data');
    $this->putJson("{$this->url}/sales/{$foreign->id}", ($this->form)())->assertNotFound();
    $this->deleteJson("{$this->url}/sales/{$foreign->id}")->assertNotFound();
    $this->patchJson("{$this->url}/commissions/{$foreign->id}", ['status' => 'paid'])->assertNotFound();
    $this->postJson("{$this->url}/commissions/pay", ['sale_ids' => [$foreign->id], 'paid_at' => '2026-12-20'])->assertUnprocessable();
    expect($foreign->refresh()->commission_status)->toBe('pending');
});

it('lista todas las ventas, con y sin vendedor, y las filtra', function () {
    ($this->commission)();
    ($this->sale)(['product_name' => 'Curso', 'org_service_id' => null, 'source_type' => 'stripe_course_checkout', 'customer_origin' => 'YEL CURSOS', 'created_at' => '2026-11-30 23:30:00']);
    ($this->sale)(['product_name' => 'Acta', 'org_service_id' => null, 'source_type' => 'service_form', 'payment_status' => 'pending']);
    ($this->sale)(['product_name' => 'Pro', 'customer_origin' => 'Storefront Web']);
    ($this->sale)(['product_name' => 'Raro', 'source_type' => null]);

    $names = fn (string $query = '') => collect($this->getJson("{$this->url}/sales?{$query}")->assertOk()->json('data'))->pluck('service')->sort()->values()->all();
    expect($names())->toBe(['Acta', 'Crear LLC', 'Curso', 'Pro', 'Raro'])
        ->and($names('channel=seller'))->toBe(['Crear LLC'])
        ->and($names('channel=direct'))->toHaveCount(4)
        ->and($names("seller_id={$this->ana->id}"))->toBe(['Crear LLC'])
        ->and($names('payment_status=pending'))->toBe(['Acta'])
        ->and($names('to=2026-11-30'))->toBe(['Curso'])
        ->and($names('from=2026-12-01'))->toHaveCount(4)
        ->and($names('origin=store'))->toBe(['Crear LLC'])
        ->and($names('origin=yel_pro'))->toBe(['Pro'])
        ->and($names('origin=course'))->toBe(['Curso'])
        ->and($names('type=course'))->toBe(['Curso'])
        ->and($names('type=service'))->not->toContain('Curso')->toContain('Crear LLC', 'Acta', 'Raro')
        ->and($names('origin=form'))->toBe(['Acta'])
        ->and($names('origin=other'))->toBe(['Raro'])
        ->and($names('search='.urlencode('josé pérez')))->toHaveCount(5)
        ->and($names('search='.urlencode('ana llc')))->toBe(['Crear LLC'])
        ->and($names('search=5550001&per_page=2'))->toHaveCount(2);
    $this->getJson("{$this->url}/sales?origin=x&type=x")->assertJsonValidationErrors(['origin', 'type']);
    $this->getJson("{$this->url}/sales?type=course")->assertJsonPath('data.0.type', 'Curso')->assertJsonPath('data.0.origin', 'Web de cursos');
});

it('resume lo cobrado y los servicios más vendidos', function () {
    ($this->sale)();
    // El mismo servicio con otro nombre guardado cuenta junto.
    ($this->sale)(['product_name' => 'LLC (nombre viejo)', 'total_amount' => 500]);
    ($this->sale)(['product_name' => 'Curso', 'org_service_id' => null, 'total_amount' => 49]);
    ($this->sale)(['payment_status' => 'pending', 'total_amount' => 300]);
    ($this->sale)(['payment_status' => 'refunded', 'total_amount' => 200]);

    $this->getJson("{$this->url}/sales/summary")->assertOk()->assertJson(['data' => [
        'collected' => 1549, 'collected_count' => 3, 'average' => 516.33,
        'to_collect' => 300, 'to_collect_count' => 1, 'refunded' => 200, 'refunded_count' => 1,
        'top_services' => [
            ['name' => 'Crear LLC', 'sales' => 2, 'total' => 1500],
            ['name' => 'Curso', 'sales' => 1, 'total' => 49],
        ],
    ]]);
});

it('edita la venta sin partir un nombre que no cambió', function () {
    $sale = ($this->sale)();
    $this->putJson("{$this->url}/sales/{$sale->id}", ($this->form)(['customer_phone' => '777']))->assertOk()->assertJsonPath('data.customer.phone', '777');
    expect($this->customer->refresh()->only(['first_name', 'last_name']))->toBe(['first_name' => 'María José', 'last_name' => 'Pérez']);

    $this->putJson("{$this->url}/sales/{$sale->id}", ($this->form)(['total_amount' => -1, 'customer_email' => 'x']))
        ->assertJsonValidationErrors(['total_amount', 'customer_email']);
});

it('al cambiar el monto conserva el porcentaje, salvo que la comisión se haya escrito a mano', function () {
    $edit = fn (OrgSale $sale) => $this->putJson("{$this->url}/sales/{$sale->id}", ($this->form)(['total_amount' => 2000, 'seller_id' => $this->ana->id]))->assertOk();
    $automatic = ($this->commission)();
    $withoutPercentage = ($this->commission)(['commission_percentage' => null, 'commission_amount' => 80]);
    $manual = ($this->commission)(['commission_is_manual' => true]);
    $oldManual = ($this->commission)(['commission_amount' => 333]);

    $this->getJson("{$this->url}/sales/{$automatic->id}/commission-preview?total_amount=2000&seller_id={$this->ana->id}")
        ->assertOk()->assertJson(['data' => ['before' => 120, 'amount' => 240, 'percentage' => 12]]);
    expect((float) $automatic->refresh()->commission_amount)->toBe(120.0);

    foreach ([[$automatic, 240.0], [$withoutPercentage, 160.0], [$manual, 120.0], [$oldManual, 333.0]] as [$sale, $expected]) {
        $edit($sale);
        expect((float) $sale->refresh()->commission_amount)->toBe($expected);
    }
});

it('al asignar un vendedor calcula su comisión con el nivel del mes', function () {
    $previous = ($this->commission)(['total_amount' => 4500, 'commission_amount' => 540]);
    $sale = ($this->sale)();
    $assign = fn (?int $sellerId) => $this->putJson("{$this->url}/sales/{$sale->id}", ($this->form)(['seller_id' => $sellerId]));

    $assign($this->luis->id)->assertOk();
    expect($sale->refresh()->only(['commission_status']))->toBe(['commission_status' => 'pending'])
        ->and((float) $sale->commission_amount)->toBe(80.0)
        ->and($sale->seller_payout_date->toDateString())->toBe('2027-01-15');

    // Con esta venta Ana pasa de $5,000: sube a 15 % en todo el mes.
    $assign($this->ana->id)->assertOk();
    expect((float) $sale->refresh()->commission_amount)->toBe(150.0)
        ->and((float) $previous->refresh()->commission_amount)->toBe(675.0);

    $assign(null)->assertOk();
    expect((float) $sale->refresh()->commission_amount)->toBe(0.0)
        ->and($sale->commission_status)->toBe('not_applicable')
        ->and($sale->seller_payout_date)->toBeNull();
});

it('deja por definir la comisión de una venta que no se puede calcular', function () {
    $form = ($this->sale)(['org_service_id' => null, 'source_type' => 'service_form', 'payment_status' => 'pending', 'paid_at' => null]);

    $this->putJson("{$this->url}/sales/{$form->id}", ($this->form)(['seller_id' => $this->ana->id]))->assertOk();
    expect($form->refresh()->commission_status)->toBe('pending')
        ->and((float) $form->commission_amount)->toBe(0.0)
        ->and($form->seller_payout_date)->toBeNull();
});

it('rechaza vendedores inactivos, a quien compró y cambios sobre una comisión pagada', function () {
    $sale = ($this->sale)();
    $edit = fn (OrgSale $sale, array $changes) => $this->putJson("{$this->url}/sales/{$sale->id}", ($this->form)($changes));

    $edit($sale, ['seller_id' => $this->member->id])->assertJsonValidationErrors('seller_id');
    OrgCompanyPartner::where('user_id', $this->ana->id)->update(['status' => 'suspended']);
    $edit($sale, ['seller_id' => $this->ana->id])->assertJsonValidationErrors('seller_id');
    OrgCompanyPartner::where('user_id', $this->ana->id)->update(['status' => 'approved', 'user_id' => $this->eva->id]);
    $edit($sale, ['seller_id' => $this->eva->id])->assertJsonValidationErrors('seller_id');

    $paid = ($this->commission)(['commission_status' => 'paid']);
    $edit($paid, ['seller_id' => $this->ana->id, 'total_amount' => 5])->assertJsonValidationErrors('total_amount');
    $edit($paid, ['seller_id' => $this->luis->id])->assertJsonValidationErrors('seller_id');
    // Lo demás sí se puede corregir, aunque el vendedor ya no esté activo.
    $edit($paid, ['seller_id' => $this->ana->id, 'product_name' => 'LLC'])->assertOk();
    expect((float) $paid->refresh()->commission_amount)->toBe(120.0);
});

it('pone cada comisión en una sola pestaña y suma lo que se debe', function () {
    ($this->commission)();
    ($this->commission)(['seller_id' => $this->luis->id, 'commission_amount' => 50, 'seller_payout_date' => '2026-12-15']);
    ($this->commission)(['commission_amount' => 30, 'seller_payout_date' => null]);
    ($this->commission)(['commission_amount' => 70, 'commission_status' => 'paid', 'commission_paid_at' => '2026-12-15']);
    ($this->commission)(['commission_amount' => 60, 'commission_status' => 'paid', 'payment_status' => 'refunded']);
    ($this->commission)(['commission_amount' => 40, 'seller_id' => null]);
    ($this->commission)(['commission_amount' => 0, 'commission_status' => 'not_applicable']);
    ($this->commission)(['commission_amount' => 90, 'payment_status' => 'failed']);
    ($this->sale)();

    $this->getJson("{$this->url}/commissions/summary")->assertOk()->assertJson(['data' => [
        'views' => [
            'pending' => ['count' => 3, 'total' => 200],
            'paid' => ['count' => 1, 'total' => 70],
            'to_deduct' => ['count' => 1, 'total' => 60],
            'unassigned' => ['count' => 1, 'total' => 40],
            'not_applicable' => ['count' => 2],
        ],
        'pending_sellers' => 2,
        'overdue' => ['count' => 1, 'total' => 50],
        'unscheduled_count' => 1,
        'next_payout' => ['date' => '2027-01-15', 'count' => 1, 'total' => 120],
    ]]);

    $amounts = fn (string $query) => array_column(array_column($this->getJson("{$this->url}/commissions?{$query}")->assertOk()->json('data'), 'commission'), 'amount');
    // Primero lo más urgente; lo que no tiene fecha, al final.
    expect($amounts(''))->toEqual([50, 120, 30])
        ->and($amounts('schedule=overdue'))->toEqual([50])
        ->and($amounts('schedule=unscheduled'))->toEqual([30])
        ->and($amounts('seller_type=internal'))->toEqual([50])
        ->and($amounts('seller_type=external'))->toEqual([120, 30])
        ->and($amounts('from=2027-01-01&to=2027-01-15'))->toEqual([120])
        ->and($amounts('view=paid&from=2026-12-15&to=2026-12-15'))->toEqual([70])
        ->and($amounts('view=unassigned'))->toEqual([40]);
});

it('ajusta una comisión a mano', function () {
    $sale = ($this->commission)();
    $patch = fn (array $data) => $this->patchJson("{$this->url}/commissions/{$sale->id}", $data);

    // Solo mover la fecha no la vuelve manual.
    $patch(['seller_payout_date' => '2027-02-01', 'commission_percentage' => 12])->assertOk()
        ->assertJsonPath('data.commission.payout_date', '2027-02-01')->assertJsonPath('data.commission.is_manual', false);
    $patch(['commission_percentage' => 20])->assertOk()
        ->assertJson(['data' => ['commission' => ['amount' => 200, 'percentage' => 20, 'is_manual' => true]]]);
    $patch(['commission_amount' => 155.5])->assertOk()
        ->assertJson(['data' => ['commission' => ['amount' => 155.5, 'percentage' => null]]]);

    $patch(['commission_percentage' => 101])->assertJsonValidationErrors('commission_percentage');
    $patch(['commission_percentage' => 10, 'commission_amount' => 5])->assertJsonValidationErrors('commission_percentage');
    $patch(['status' => 'paid', 'commission_paid_at' => '2026-12-21'])->assertJsonValidationErrors('commission_paid_at');

    // La fecha programada y la real se guardan por separado.
    $patch(['status' => 'paid'])->assertOk()
        ->assertJsonPath('data.commission.paid_at', '2026-12-20')->assertJsonPath('data.commission.payout_date', '2027-02-01');
    $patch(['commission_amount' => 1])->assertJsonValidationErrors('commission_amount');
    $patch(['status' => 'pending', 'commission_amount' => 1])->assertOk()->assertJsonPath('data.commission.paid_at', null);
});

it('paga y programa varias comisiones juntas, o ninguna', function () {
    $ids = [($this->commission)()->id, ($this->commission)(['commission_amount' => 30.25])->id];
    $pay = fn (array $ids, string $date = '2026-12-19') => $this->postJson("{$this->url}/commissions/pay", ['sale_ids' => $ids, 'paid_at' => $date]);

    foreach ([['commission_amount' => 0], ['seller_id' => null], ['payment_status' => 'refunded'], ['commission_status' => 'paid']] as $changes) {
        $pay([...$ids, ($this->commission)($changes)->id])->assertJsonValidationErrors('sale_ids');
    }
    $pay($ids, '2026-12-21')->assertJsonValidationErrors('paid_at');
    expect(OrgSale::whereKey($ids)->pluck('commission_status')->all())->toBe(['pending', 'pending']);

    $this->postJson("{$this->url}/commissions/schedule", ['sale_ids' => $ids, 'date' => '2027-01-30'])->assertOk()->assertJsonPath('data.count', 2);
    $pay($ids)->assertOk()->assertJson(['data' => ['count' => 2, 'total' => 150.25]]);
    $pay($ids)->assertJsonValidationErrors('sale_ids');
    expect(OrgSale::find($ids[0]))
        ->commission_paid_at->toDateString()->toBe('2026-12-19')
        ->seller_payout_date->toDateString()->toBe('2027-01-30');
});

it('ordena a quienes más venden en el periodo', function () {
    ($this->commission)();
    ($this->commission)(['seller_id' => $this->luis->id, 'total_amount' => 3000, 'commission_amount' => 240, 'paid_at' => '2026-11-10 10:00:00']);
    ($this->commission)(['payment_status' => 'pending', 'total_amount' => 9000]);

    $top = fn (string $period) => array_column($this->getJson("{$this->url}/commissions/top-sellers?period={$period}")->assertOk()->json('data'), 'total', 'name');
    expect($top('month'))->toEqual(['Ana' => 1000])->and($top('year'))->toEqual(['Luis' => 3000, 'Ana' => 1000]);
});

it('descarga Excel y PDF con los filtros, sin ejecutar fórmulas de los nombres', function () {
    $this->customer->update(['first_name' => '=1+1', 'last_name' => null]);
    ($this->commission)();
    ($this->sale)(['product_name' => 'Curso']);

    $path = $this->get("{$this->url}/sales/export?channel=seller")->assertOk()->baseResponse->getFile()->getPathname();
    $sheet = IOFactory::createReader('Xlsx')->load($path)->getActiveSheet();
    expect($sheet->getHighestRow())->toBe(2)
        ->and($sheet->getCell('B2')->getDataType())->toBe('s')
        ->and($sheet->getCell('G2')->getValue())->toEqual(1000);

    foreach (['sales/export?format=pdf', 'commissions/export?format=pdf'] as $url) {
        expect($this->get("{$this->url}/{$url}")->assertOk()->getContent())->toStartWith('%PDF');
    }
    $this->get("{$this->url}/commissions/export")->assertOk();
    expect(SalesExport::PAYMENT)->toHaveKeys(['paid', 'pending', 'failed', 'refunded']);
});
