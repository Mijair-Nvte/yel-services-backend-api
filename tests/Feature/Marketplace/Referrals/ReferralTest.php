<?php

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgSale;
use App\Models\OrgService;
use App\Models\User;
use App\Services\Marketplace\StripeCheckout;
use App\Services\Partner\SellerManagementService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Cashier\Events\WebhookReceived;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Stripe\Checkout\Session;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false]);
    Queue::fake();
    Mail::fake();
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
    $table('org_companies', ['uid', 'name'], ['owner_id']);
    $table('org_services', ['uid', 'name', 'availability_type'], ['org_company_id', 'default_assignee_id'], function (Blueprint $t) {
        $t->decimal('price', 10, 2);
        $t->json('available_states')->nullable();
        $t->boolean('is_active')->default(true);
    });
    $table('org_customers', ['uid', 'contact_id', 'first_name', 'last_name', 'email', 'phone', 'metadata'], ['org_company_id', 'user_id']);
    $table('org_service_orders', ['uid', 'status', 'metadata'], ['org_company_id', 'org_sale_id', 'org_service_id', 'org_customer_id', 'assigned_to']);
    $table('org_sales', [
        'uid', 'source_type', 'source_id', 'customer_origin', 'product_name', 'payment_status', 'referral_code',
    ], ['org_company_id', 'org_customer_id', 'org_service_id', 'seller_id'], function (Blueprint $t) {
        $t->decimal('total_amount', 10, 2);
        $t->decimal('commission_amount', 10, 2)->default(0);
        $t->string('commission_status')->default('not_applicable');
        $t->date('seller_payout_date')->nullable();
    });
    $table('org_seller_types', ['name', 'slug'], ['org_company_id'], fn (Blueprint $t) => $t->boolean('is_active')->default(true));
    $table('org_partner_tiers', ['uid', 'name', 'features', 'color_theme'], ['org_company_id', 'org_seller_type_id'], function (Blueprint $t) {
        $t->decimal('min_sales_volume', 12, 2);
        $t->decimal('max_sales_volume', 12, 2)->nullable();
        $t->decimal('commission_percentage', 5, 2);
        $t->boolean('is_active')->default(true);
    });
    $table('org_company_partners', ['referral_code', 'tax_form_type', 'tax_form_data'], [
        'org_company_id', 'user_id', 'org_seller_type_id', 'org_partner_tier_id',
    ], function (Blueprint $t) {
        $t->string('status')->default('pending');
        $t->decimal('lifetime_sales_volume', 12, 2)->default(0);
        $t->unique(['org_company_id', 'user_id']);
    });
    Schema::create('org_service_default_followers', function (Blueprint $t) {
        $t->foreignId('org_service_id');
        $t->foreignId('user_id');
        $t->timestamps();
    });
    foreach (['2026_04_20_163411_create_permission_tables', '2026_12_22_100000_add_payment_details_to_org_sales_table', '2026_12_22_130000_add_referral_program_columns', '2026_12_22_150000_add_seller_type_changed_at_to_org_company_partners', '2026_12_22_160000_add_commission_tracking_to_org_sales'] as $file) {
        (require database_path("migrations/{$file}.php"))->up();
    }

    [$this->ana, $this->luis, $this->buyer] = User::withoutEvents(fn () => array_map(
        fn (string $name) => User::forceCreate(['name' => $name, 'email' => strtolower($name).'@correo.test']), ['Ana', 'Luis', 'Eva']
    ));
    $this->company = (new OrgCompany)->forceFill(['name' => 'YEL']);
    $this->company->save();
    Role::create(['name' => 'partner', 'guard_name' => 'web', config('permission.column_names.team_foreign_key') => $this->company->id]);
    $this->url = "/api/v1/marketplace/{$this->company->uid}";

    foreach (['external' => [12, 15, 18], 'internal' => [8, 10, 12]] as $slug => $percentages) {
        $typeId = DB::table('org_seller_types')->insertGetId(['org_company_id' => $this->company->id, 'name' => $slug, 'slug' => $slug]);
        foreach ([0, 5001, 15001] as $i => $min) {
            DB::table('org_partner_tiers')->insert([
                'uid' => "{$slug}_{$i}", 'org_company_id' => $this->company->id, 'org_seller_type_id' => $typeId,
                'name' => 'Nivel '.($i + 1), 'min_sales_volume' => $min, 'commission_percentage' => $percentages[$i],
            ]);
        }
        $this->types[$slug] = $typeId;
    }
});

function seller($test, User $user, array $changes = []): OrgCompanyPartner
{
    return OrgCompanyPartner::create([
        'org_company_id' => $test->company->id, 'user_id' => $user->id, 'org_seller_type_id' => $test->types['external'],
        'referral_code' => strtoupper($user->name).'-1', 'status' => 'approved', 'terms_accepted_at' => now(), ...$changes,
    ]);
}

/** Eva compra en la tienda y Stripe confirma el pago. */
function purchase($test, string $id, float $price, ?string $code, array $extra = [], ?User $buyer = null): array
{
    $service = (new OrgService)->forceFill(['org_company_id' => $test->company->id, 'name' => "Servicio {$id}", 'price' => $price]);
    $service->save();
    $metadata = app(StripeCheckout::class)->metadata($test->company, $buyer ?? $test->buyer, 'TX', collect([$service]), $code);
    $session = [
        'id' => $id, 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => "pi_{$id}",
        'metadata' => array_map('strval', $metadata), 'customer_details' => [], ...$extra,
    ];
    WebhookReceived::dispatch(['type' => 'checkout.session.completed', 'data' => ['object' => $session]]);

    return $session;
}

function refund(string $id): void
{
    WebhookReceived::dispatch(['type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => "pi_{$id}", 'refunded' => true]]]);
}

function commissions(): array
{
    return OrgSale::orderBy('id')->get()->map(fn ($sale) => [(float) $sale->commission_percentage, (float) $sale->commission_amount, $sale->commission_status])->all();
}

it('pide sesión', function () {
    $this->getJson("{$this->url}/referrals")->assertUnauthorized();
    $this->postJson("{$this->url}/referrals/join", ['terms' => true])->assertUnauthorized();
});

it('invita con los niveles externos a quien todavía no participa', function () {
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/referrals")->assertOk()
        ->assertJsonPath('data.status', 'guest')
        ->assertJsonPath('data.referral_code', null)
        ->assertJsonPath('data.percentage', null)
        ->assertJsonPath('data.tiers.*.percentage', [12, 15, 18])
        ->assertJsonPath('data.payout_day', 15);
    $this->getJson("{$this->url}/referrals/summary")->assertForbidden();
    $this->getJson("{$this->url}/referrals/sales")->assertForbidden();
});

it('une al instante como externo y guarda las políticas aceptadas', function () {
    Sanctum::actingAs($this->ana);
    $this->postJson("{$this->url}/referrals/join")->assertJsonValidationErrors('terms');
    expect(OrgCompanyPartner::count())->toBe(0);

    $code = $this->postJson("{$this->url}/referrals/join", ['terms' => true])->assertOk()
        ->assertJsonPath('data.status', 'member')->json('data.referral_code');
    $this->postJson("{$this->url}/referrals/join", ['terms' => true])->assertOk()->assertJsonPath('data.referral_code', $code);

    expect($code)->not->toBeEmpty()
        ->and(OrgCompanyPartner::sole())
        ->status->toBe('approved')->source->toBe('marketplace')->terms_version->toBe('2026-12')
        ->org_seller_type_id->toBe($this->types['external'])->terms_accepted_at->not->toBeNull();
});

it('pide aceptar las políticas a quien viene de YEL Pro y conserva su código', function () {
    seller($this, $this->ana, ['terms_accepted_at' => null]);
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/referrals")->assertJsonPath('data.status', 'guest');
    $this->postJson("{$this->url}/referrals/join", ['terms' => true])->assertJsonPath('data.referral_code', 'ANA-1');
    expect(OrgCompanyPartner::sole()->source)->toBeNull();
});

it('muestra sus propios niveles al interno, sin pedirle que se una', function () {
    seller($this, $this->ana, ['terms_accepted_at' => null, 'org_seller_type_id' => $this->types['internal']]);
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/referrals")->assertJsonPath('data.status', 'member')->assertJsonPath('data.tiers.*.percentage', [8, 10, 12]);
    purchase($this, 'a', 1000, 'ANA-1');
    expect(commissions())->toBe([[8.0, 80.0, 'pending']]);
});

it('no deja volver a entrar a quien está suspendido, ni le genera ventas', function () {
    seller($this, $this->ana, ['status' => 'suspended']);
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/referrals")->assertJsonPath('data.status', 'suspended')->assertJsonPath('data.referral_code', null);
    $this->postJson("{$this->url}/referrals/join", ['terms' => true])->assertUnprocessable();
    purchase($this, 'a', 1000, 'ANA-1');
    expect(OrgSale::sole())->seller_id->toBeNull()->commission_status->toBe('not_applicable');
});

it('lleva el código a Stripe', function () {
    $service = (new OrgService)->forceFill(['org_company_id' => $this->company->id, 'name' => 'LLC', 'price' => 100, 'availability_type' => 'all']);
    $service->save();
    $this->partialMock(StripeCheckout::class)->shouldReceive('open')->once()
        ->withArgs(fn ($company, $user, $state, $services, $code) => $code === 'ANA-1')
        ->andReturn(Session::constructFrom(['url' => 'https://checkout.stripe.test/1']));
    Sanctum::actingAs($this->buyer);

    $this->postJson("{$this->url}/checkout", ['state' => 'TX', 'service_uids' => [$service->uid], 'referral_code' => 'ANA-1'])->assertCreated();
});

it('registra la venta sin comisión si el código no sirve', function (?string $code) {
    seller($this, $this->ana);
    $other = OrgCompany::create(['name' => 'Otra']);
    seller($this, $this->luis, ['org_company_id' => $other->id]);
    purchase($this, 'a', 1000, $code);

    expect(OrgSale::sole())->seller_id->toBeNull()->referral_code->toBeNull()->commission_amount->toBe('0.00')->payment_status->toBe('paid');
})->with([null, 'NO-EXISTE', 'LUIS-1']);

it('no paga comisión por comprar con el código propio', function () {
    seller($this, $this->ana);
    purchase($this, 'a', 1000, 'ANA-1', buyer: $this->ana);

    expect(OrgSale::sole()->seller_id)->toBeNull();
});

it('recalcula todo el mes al subir de nivel, como el ejemplo de la guía', function () {
    seller($this, $this->ana);
    purchase($this, 'a', 4800, 'ANA-1');
    expect(commissions())->toBe([[12.0, 576.0, 'pending']]);

    $session = purchase($this, 'b', 600, 'ANA-1');
    WebhookReceived::dispatch(['type' => 'checkout.session.completed', 'data' => ['object' => $session]]); // Aviso repetido
    expect(commissions())->toBe([[15.0, 720.0, 'pending'], [15.0, 90.0, 'pending']]);

    Sanctum::actingAs($this->ana);
    $this->getJson("{$this->url}/referrals")->assertJsonPath('data.percentage', 15);
});

it('usa los límites de la guía', function (float $price, float $percentage) {
    seller($this, $this->ana);
    purchase($this, 'a', $price, 'ANA-1');

    expect(commissions()[0][0])->toBe($percentage);
})->with([[1, 12], [5000, 12], [5001, 15], [15000, 15], [15001, 18]]);

it('empieza cada mes desde el primer nivel y no toca el anterior', function () {
    seller($this, $this->ana);
    purchase($this, 'a', 4000, 'ANA-1');
    $this->travelTo('2027-01-01 00:00:01');
    purchase($this, 'b', 4000, 'ANA-1');

    expect(commissions())->toBe([[12.0, 480.0, 'pending'], [12.0, 480.0, 'pending']]);
});

it('suma las ventas de YEL Pro para el nivel, sin recalcular su comisión', function () {
    seller($this, $this->ana);
    $sale = ['org_company_id' => $this->company->id, 'seller_id' => $this->ana->id, 'payment_status' => 'paid', 'commission_status' => 'pending'];
    OrgSale::create([...$sale, 'org_service_id' => 1, 'total_amount' => 4800, 'commission_amount' => 576]);
    OrgSale::create([...$sale, 'total_amount' => 90000]); // Un curso no cuenta
    purchase($this, 'b', 600, 'ANA-1');

    expect(commissions())->toBe([[0.0, 576.0, 'pending'], [0.0, 0.0, 'pending'], [15.0, 90.0, 'pending']]);
});

it('respeta el monto que escribió el equipo y lo ya pagado', function () {
    seller($this, $this->ana);
    foreach (['a', 'b', 'c'] as $id) {
        purchase($this, $id, 1000, 'ANA-1');
    }
    [$custom, $paid] = OrgSale::orderBy('id')->get()->all();
    $custom->update(['commission_amount' => 200]);
    $paid->update(['commission_status' => 'paid']);
    purchase($this, 'd', 3000, 'ANA-1');

    expect(commissions())->toBe([[12.0, 200.0, 'pending'], [12.0, 120.0, 'paid'], [15.0, 150.0, 'pending'], [15.0, 450.0, 'pending']]);
});

it('espera la confirmación del banco para dar la comisión', function () {
    seller($this, $this->ana);
    $session = purchase($this, 'a', 1000, 'ANA-1', ['payment_status' => 'unpaid']);
    expect(OrgSale::sole())->seller_id->toBe($this->ana->id)->commission_status->toBe('not_applicable')->commission_amount->toBe('0.00');

    WebhookReceived::dispatch(['type' => 'checkout.session.async_payment_succeeded', 'data' => ['object' => [...$session, 'payment_status' => 'paid']]]);
    expect(commissions())->toBe([[12.0, 120.0, 'pending']]);
});

it('retira la comisión al reembolsar, o la deja por descontar si ya se pagó', function () {
    seller($this, $this->ana);
    purchase($this, 'a', 1000, 'ANA-1');
    purchase($this, 'b', 2000, 'ANA-1');
    OrgSale::where('source_id', 'b')->sole()->update(['commission_status' => 'paid']);
    refund('a');
    refund('b');
    Sanctum::actingAs($this->ana);

    expect(commissions())->toBe([[12.0, 0.0, 'not_applicable'], [12.0, 240.0, 'paid']]);
    $this->getJson("{$this->url}/referrals/summary")
        ->assertJsonPath('data.month.volume', 0)
        ->assertJsonPath('data.earnings', ['sales' => 0, 'projected' => 0, 'confirmed' => 0, 'paid' => 240, 'to_deduct' => 240]);
    expect($this->getJson("{$this->url}/referrals/sales")->json('data.*.stage'))->toBe(['to_deduct', 'cancelled']);
});

it('resume el nivel y las ganancias', function () {
    seller($this, $this->ana);
    seller($this, $this->luis);
    $this->travelTo('2026-11-10 12:00:00');
    purchase($this, 'a', 1000, 'ANA-1');
    $this->travelTo('2026-12-20 12:00:00');
    purchase($this, 'b', 4800, 'ANA-1');
    purchase($this, 'c', 9000, 'LUIS-1');
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/referrals/summary")->assertOk()->assertExactJson(['data' => [
        'month' => ['volume' => 4800, 'tier_uid' => 'external_0', 'next_tier_uid' => 'external_1', 'missing_for_next' => 201],
        'earnings' => ['sales' => 2, 'projected' => 576, 'confirmed' => 120, 'paid' => 0, 'to_deduct' => 0],
    ]]);
    $sales = $this->getJson("{$this->url}/referrals/sales")->assertOk()->assertJsonCount(2, 'data');
    expect($sales->json('data.*.stage'))->toBe(['projected', 'confirmed'])
        ->and($sales->json('data.0.customer'))->toBe('Eva')
        ->and($sales->content())->not->toContain('eva@correo.test');
});

it('al pasar a un vendedor de externo a interno, solo cambian sus ventas nuevas', function () {
    $partner = seller($this, $this->ana);
    purchase($this, 'cs_1', 1000, 'ANA-1');

    $this->travel(1)->hours();
    $partner = app(SellerManagementService::class)->changeType($partner, 'internal');
    purchase($this, 'cs_2', 1000, $partner->referral_code);

    expect($partner->referral_code)->toBe('ANA-1')
        ->and(commissions())->toBe([[12.0, 120.0, 'pending'], [8.0, 80.0, 'pending']]);
});

it('al pasar de interno a externo no sube las ventas que hizo como interno', function () {
    $partner = seller($this, $this->ana, ['org_seller_type_id' => $this->types['internal']]);
    purchase($this, 'cs_1', 4000, 'ANA-1');

    $this->travel(1)->hours();
    app(SellerManagementService::class)->changeType($partner, 'external');
    purchase($this, 'cs_2', 500, 'ANA-1');
    purchase($this, 'cs_3', 1000, 'ANA-1');

    // El nivel cuenta los $5,500 del mes, pero el recálculo solo alcanza a las ventas hechas como externo.
    expect(commissions())->toBe([[8.0, 320.0, 'pending'], [15.0, 75.0, 'pending'], [15.0, 150.0, 'pending']]);
});

it('un vendedor suspendido no gana y al reactivarlo su mismo código vuelve a ganar', function () {
    $partner = seller($this, $this->ana);
    $sellers = app(SellerManagementService::class);

    $sellers->suspend($partner);
    purchase($this, 'cs_1', 1000, 'ANA-1');
    $sellers->approve($partner);
    purchase($this, 'cs_2', 1000, 'ANA-1');

    expect(commissions())->toBe([[0.0, 0.0, 'not_applicable'], [12.0, 120.0, 'pending']]);
});

it('programa el pago para el día 15 del mes siguiente y respeta la fecha que puso el equipo', function () {
    seller($this, $this->ana);
    purchase($this, 'a', 1000, 'ANA-1');
    expect(OrgSale::first()->seller_payout_date->toDateString())->toBe('2027-01-15');

    OrgSale::first()->update(['seller_payout_date' => '2027-01-30']);
    purchase($this, 'b', 5000, 'ANA-1');
    expect(OrgSale::pluck('seller_payout_date')->map->toDateString()->all())->toBe(['2027-01-30', '2027-01-15'])
        ->and(commissions()[0][0])->toBe(15.0);

    refund('b');
    expect(OrgSale::latest('id')->first()->seller_payout_date)->toBeNull();
});

it('no recalcula una comisión marcada como escrita a mano', function () {
    seller($this, $this->ana);
    purchase($this, 'a', 1000, 'ANA-1');
    // Mismo monto que el automático, pero fijado por el equipo.
    OrgSale::first()->update(['commission_is_manual' => true]);
    purchase($this, 'b', 5000, 'ANA-1');

    expect(commissions()[0])->toBe([12.0, 120.0, 'pending']);
});
