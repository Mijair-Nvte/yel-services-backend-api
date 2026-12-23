<?php

use App\Jobs\SendSaleToGHLDispatcherJob;
use App\Mail\Marketplace\PurchaseConfirmationMail;
use App\Mail\Store\InternalSaleNotificationMail;
use App\Models\OrgCompany;
use App\Models\OrgCustomer;
use App\Models\OrgSale;
use App\Models\OrgService;
use App\Models\OrgServiceOrder;
use App\Models\User;
use App\Services\Marketplace\StripeCheckout;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Cashier\Events\WebhookReceived;
use Laravel\Sanctum\Sanctum;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiConnectionException;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas del pago.
beforeEach(function () {
    config(['activitylog.enabled' => false]);
    $table = function (string $name, Closure $columns) {
        Schema::create($name, function (Blueprint $table) use ($columns) {
            $table->id();
            $columns($table);
            $table->timestamps();
            $table->softDeletes();
        });
    };

    $table('users', function (Blueprint $t) {
        $t->string('name');
        $t->string('email');
        $t->string('password')->nullable();
    });
    $table('org_companies', function (Blueprint $t) {
        $t->string('uid');
        $t->string('name');
        $t->foreignId('owner_id')->nullable();
    });
    $table('org_services', function (Blueprint $t) {
        $t->string('uid');
        $t->foreignId('org_company_id');
        $t->string('name');
        $t->decimal('price', 10, 2)->nullable();
        $t->string('availability_type')->default('all');
        $t->json('available_states')->nullable();
        $t->foreignId('default_assignee_id')->nullable();
        $t->boolean('is_active')->default(true);
    });
    $table('org_customers', function (Blueprint $t) {
        $t->string('contact_id')->nullable();
        $t->string('uid');
        $t->foreignId('org_company_id');
        $t->foreignId('user_id')->nullable();
        $t->string('first_name')->nullable();
        $t->string('last_name')->nullable();
        $t->string('email')->nullable();
        $t->string('phone')->nullable();
    });
    $table('org_sales', function (Blueprint $t) {
        $t->string('uid');
        foreach (['org_company_id', 'org_customer_id', 'org_service_id', 'seller_id'] as $column) {
            $t->foreignId($column)->nullable();
        }
        foreach (['source_type', 'source_id', 'customer_origin', 'product_name', 'payment_status', 'commission_status'] as $column) {
            $t->string($column)->nullable();
        }
        $t->decimal('total_amount', 10, 2);
    });
    $table('org_service_orders', function (Blueprint $t) {
        $t->string('uid');
        foreach (['org_company_id', 'org_sale_id', 'org_service_id', 'org_customer_id'] as $column) {
            $t->foreignId($column);
        }
        $t->foreignId('assigned_to')->nullable();
        $t->string('status');
        $t->json('metadata')->nullable();
    });
    Schema::create('org_service_default_followers', function (Blueprint $t) {
        $t->foreignId('org_service_id');
        $t->foreignId('user_id');
        $t->timestamps();
    });
    (require database_path('migrations/2026_12_22_100000_add_payment_details_to_org_sales_table.php'))->up();

    Mail::fake();
    Queue::fake();

    // Sin eventos: al crear una cuenta real también se crea su perfil.
    [$this->owner, $this->buyer] = User::withoutEvents(fn () => [
        User::forceCreate(['name' => 'Dueña', 'email' => 'duena@yel.test']),
        User::forceCreate(['name' => 'Ana López', 'email' => 'ana@cliente.test']),
    ]);
    $this->company = (new OrgCompany)->forceFill(['name' => 'YEL', 'owner_id' => $this->owner->id]);
    $this->company->save();
    $this->url = "/api/v1/marketplace/{$this->company->uid}";

    $this->llc = checkoutService($this->company, 'LLC', 1200);
    $this->logo = checkoutService($this->company, 'Logo', 99.99);

    $this->stripe = $this->partialMock(StripeCheckout::class);
});

function checkoutService(OrgCompany $company, string $name, ?float $price, array $extra = []): OrgService
{
    $service = (new OrgService)->forceFill(['org_company_id' => $company->id, 'name' => $name, 'price' => $price, ...$extra]);
    $service->save();

    return $service;
}

/** Lo que Stripe devuelve de una compra hecha por Ana en Virginia. */
function stripeSession($test, array $services, array $extra = []): array
{
    return [
        'id' => 'cs_test_1',
        'status' => 'complete',
        'payment_status' => 'paid',
        'payment_intent' => 'pi_test_1',
        'metadata' => array_map('strval', app(StripeCheckout::class)->metadata($test->company, $test->buyer, 'VA', collect($services))),
        'customer_details' => ['name' => 'Tarjeta De Otro', 'email' => 'otro@correo.test', 'phone' => '+15550001111'],
        ...$extra,
    ];
}

function stripeNotifies(string $type, array $session): void
{
    WebhookReceived::dispatch(['type' => $type, 'data' => ['object' => $session]]);
}

it('pide sesión para pagar', function () {
    $this->postJson("{$this->url}/checkout", ['state' => 'VA', 'service_uids' => [$this->llc->uid]])->assertUnauthorized();
});

it('abre el pago con el precio de la base de datos y no registra ventas todavía', function () {
    $this->stripe->shouldReceive('open')->once()
        ->withArgs(fn ($company, $user, $state, $services) => $user->is($this->buyer) && $state === 'VA' && (float) $services->sum('price') === 1299.99)
        ->andReturn(Session::constructFrom(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/1']));
    Sanctum::actingAs($this->buyer);

    $this->postJson("{$this->url}/checkout", ['state' => 'VA', 'service_uids' => [$this->llc->uid, $this->logo->uid]])
        ->assertCreated()
        ->assertExactJson(['data' => ['url' => 'https://checkout.stripe.test/1']]);
    expect(OrgSale::count())->toBe(0);
});

it('rechaza servicios que no se pueden comprar', function (Closure $service) {
    $this->stripe->shouldNotReceive('open');
    Sanctum::actingAs($this->buyer);

    $this->postJson("{$this->url}/checkout", ['state' => 'VA', 'service_uids' => [$this->llc->uid, $service->call($this)->uid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('service_uids');
})->with([
    'excluido en el estado' => fn () => checkoutService($this->company, 'Escritura', 50, ['availability_type' => 'restricted', 'available_states' => ['VA', 'WI']]),
    'sin precio' => fn () => checkoutService($this->company, 'Trust', null),
    'inactivo' => fn () => checkoutService($this->company, 'Viejo', 50, ['is_active' => false]),
    'de otra empresa' => fn () => checkoutService(OrgCompany::create(['name' => 'Otra']), 'Ajeno', 50),
]);

it('vende un servicio restringido en los demás estados', function () {
    $service = checkoutService($this->company, 'Escritura', 50, ['availability_type' => 'restricted', 'available_states' => ['WI']]);
    $this->stripe->shouldReceive('open')->once()->andReturn(Session::constructFrom(['url' => 'https://checkout.stripe.test/1']));
    Sanctum::actingAs($this->buyer);

    $this->postJson("{$this->url}/checkout", ['state' => 'VA', 'service_uids' => [$service->uid]])->assertCreated();
});

it('exige un estado válido', function (?string $state) {
    Sanctum::actingAs($this->buyer);
    $this->postJson("{$this->url}/checkout", ['state' => $state, 'service_uids' => [$this->llc->uid]])->assertJsonValidationErrors('state');
})->with([null, 'XX']);

it('avisa si Stripe no responde', function () {
    $this->stripe->shouldReceive('open')->andThrow(new ApiConnectionException('sin red'));
    Sanctum::actingAs($this->buyer);

    $this->postJson("{$this->url}/checkout", ['state' => 'VA', 'service_uids' => [$this->llc->uid]])->assertStatus(502);
});

it('registra en org_sales una venta sin vendedor y una orden de trabajo por servicio', function () {
    $session = stripeSession($this, [$this->llc, $this->logo]);
    $this->llc->update(['price' => 9999]); // Cambió mientras pagaba: vale lo que se cobró.
    stripeNotifies('checkout.session.completed', $session);

    expect(OrgSale::orderBy('id')->get(['product_name', 'total_amount', 'payment_status', 'source_id', 'customer_state', 'seller_id', 'commission_status'])->toArray())->toBe([
        ['product_name' => 'LLC', 'total_amount' => '1200.00', 'payment_status' => 'paid', 'source_id' => 'cs_test_1', 'customer_state' => 'VA', 'seller_id' => null, 'commission_status' => 'not_applicable'],
        ['product_name' => 'Logo', 'total_amount' => '99.99', 'payment_status' => 'paid', 'source_id' => 'cs_test_1', 'customer_state' => 'VA', 'seller_id' => null, 'commission_status' => 'not_applicable'],
    ])
        ->and(OrgServiceOrder::count())->toBe(2)
        ->and(OrgCustomer::sole())->user_id->toBe($this->buyer->id)->email->toBe('ana@cliente.test')->first_name->toBe('Ana');

    Mail::assertQueued(PurchaseConfirmationMail::class, 1);
    Mail::assertQueued(PurchaseConfirmationMail::class, fn ($mail) => $mail->hasTo('ana@cliente.test')
        && str_contains($mail->render(), '1,299.99'));
    Mail::assertQueued(InternalSaleNotificationMail::class, 2);
    Queue::assertPushed(SendSaleToGHLDispatcherJob::class, 2);
});

it('no duplica la venta si Stripe repite el aviso, ni revive una borrada en el panel', function () {
    $session = stripeSession($this, [$this->llc]);
    stripeNotifies('checkout.session.completed', $session);
    stripeNotifies('checkout.session.completed', $session);
    OrgSale::sole()->delete();
    stripeNotifies('checkout.session.completed', $session);

    expect(OrgSale::withTrashed()->count())->toBe(1)->and(OrgServiceOrder::count())->toBe(1);
    Mail::assertQueued(PurchaseConfirmationMail::class, 1);
});

it('no registra carritos abandonados', function () {
    stripeNotifies('checkout.session.expired', stripeSession($this, [$this->llc], ['status' => 'expired', 'payment_status' => 'unpaid']));

    expect(OrgSale::count())->toBe(0);
});

it('deja la venta pendiente hasta que el banco confirma', function () {
    $session = stripeSession($this, [$this->llc]);
    stripeNotifies('checkout.session.completed', [...$session, 'payment_status' => 'unpaid']);
    expect(OrgSale::sole()->payment_status)->toBe('pending')->and(OrgServiceOrder::count())->toBe(0);
    Mail::assertNothingQueued();

    stripeNotifies('checkout.session.async_payment_succeeded', $session);
    expect(OrgSale::sole()->payment_status)->toBe('paid')->and(OrgServiceOrder::count())->toBe(1);
    Mail::assertQueued(PurchaseConfirmationMail::class, 1);
});

it('marca la venta como fallida si el banco rechaza', function () {
    $session = stripeSession($this, [$this->llc], ['payment_status' => 'unpaid']);
    stripeNotifies('checkout.session.completed', $session);
    stripeNotifies('checkout.session.async_payment_failed', $session);

    expect(OrgSale::sole()->payment_status)->toBe('failed')->and(OrgServiceOrder::count())->toBe(0);
});

it('marca las ventas al reembolsar todo el pago, no con uno parcial', function () {
    stripeNotifies('checkout.session.completed', stripeSession($this, [$this->llc, $this->logo]));
    expect(OrgSale::whereNotNull('paid_at')->count())->toBe(2);

    stripeNotifies('charge.refunded', ['payment_intent' => 'pi_test_1', 'refunded' => false]);
    expect(OrgSale::where('payment_status', 'paid')->count())->toBe(2);

    stripeNotifies('charge.refunded', ['payment_intent' => 'pi_test_1', 'refunded' => true]);
    stripeNotifies('checkout.session.completed', stripeSession($this, [$this->llc, $this->logo]));
    expect(OrgSale::where('payment_status', 'refunded')->count())->toBe(2);
});

it('no toca otras ventas cuando se reembolsa un cobro ajeno a la tienda', function () {
    OrgSale::create(['org_company_id' => $this->company->id, 'total_amount' => 50, 'payment_status' => 'paid']);
    stripeNotifies('charge.refunded', ['payment_intent' => null, 'refunded' => true]);
    stripeNotifies('charge.refunded', ['payment_intent' => 'pi_ajeno', 'refunded' => true]);

    expect(OrgSale::sole()->payment_status)->toBe('paid');
});

it('no liga la compra con el cliente de otra cuenta que comparte teléfono', function () {
    OrgCustomer::create(['org_company_id' => $this->company->id, 'email' => 'vecino@correo.test', 'phone' => '+15550001111']);
    stripeNotifies('checkout.session.completed', stripeSession($this, [$this->llc]));

    expect(OrgSale::sole()->customer->email)->toBe('ana@cliente.test');
});

it('usa la ficha que ya existe con ese correo, la liga a la cuenta y no crea otra', function () {
    $lead = OrgCustomer::create(['org_company_id' => $this->company->id, 'email' => 'ana@cliente.test', 'first_name' => 'Ana CRM', 'contact_id' => 'ghl_1']);
    $this->buyer->update(['email' => 'Ana@Cliente.test']);

    stripeNotifies('checkout.session.completed', stripeSession($this, [$this->llc]));
    stripeNotifies('checkout.session.completed', [...stripeSession($this, [$this->logo]), 'id' => 'cs_otra']);

    expect(OrgCustomer::sole())->id->toBe($lead->id)->user_id->toBe($this->buyer->id)->first_name->toBe('Ana CRM')
        ->and(OrgSale::where('org_customer_id', $lead->id)->count())->toBe(2);
});

it('no registra la compra en una ficha que pertenece a otra cuenta', function () {
    $other = OrgCustomer::create(['org_company_id' => $this->company->id, 'email' => 'ana@cliente.test', 'user_id' => 999]);
    stripeNotifies('checkout.session.completed', stripeSession($this, [$this->llc]));

    expect(OrgSale::sole()->customer)->id->not->toBe($other->id)->user_id->toBe($this->buyer->id)
        ->and($other->fresh()->user_id)->toBe(999);
});

it('no guarda nada a medias si falla el registro, para que Stripe reintente', function () {
    $session = stripeSession($this, [$this->llc]);
    Schema::rename('org_service_orders', 'fuera');

    expect(fn () => stripeNotifies('checkout.session.completed', $session))->toThrow(Exception::class);
    expect(OrgSale::count())->toBe(0);

    Schema::rename('fuera', 'org_service_orders');
    stripeNotifies('checkout.session.completed', $session);
    expect(OrgSale::count())->toBe(1);
});

it('confirma el pago al volver aunque el aviso no haya llegado', function () {
    $this->stripe->shouldReceive('find')->once()->andReturn(stripeSession($this, [$this->llc, $this->logo]));
    Sanctum::actingAs($this->buyer);

    $this->getJson("{$this->url}/checkout/cs_test_1")
        ->assertOk()
        ->assertJsonPath('data.payment_status', 'paid')
        ->assertJsonPath('data.total_amount', '1299.99')
        ->assertJsonPath('data.items.0.service_uid', $this->llc->uid);
    $this->getJson("{$this->url}/checkout/cs_test_1")->assertOk();
    expect(OrgSale::count())->toBe(2);
});

it('informa que no se pagó si la persona salió de Stripe', function () {
    $this->stripe->shouldReceive('find')->andReturn(stripeSession($this, [$this->llc], ['status' => 'open', 'payment_status' => 'unpaid']));
    Sanctum::actingAs($this->buyer);

    $this->getJson("{$this->url}/checkout/cs_test_1")->assertOk()->assertJsonPath('data.payment_status', 'unpaid');
    expect(OrgSale::count())->toBe(0);
});

it('no muestra compras de otra persona', function (bool $registered) {
    $session = stripeSession($this, [$this->llc]);
    $this->stripe->shouldReceive('find')->andReturn($session);
    if ($registered) {
        stripeNotifies('checkout.session.completed', $session);
    }
    Sanctum::actingAs($this->owner);

    $this->getJson("{$this->url}/checkout/cs_test_1")->assertNotFound();
})->with([true, false]);
