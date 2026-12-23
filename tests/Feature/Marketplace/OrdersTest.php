<?php

use App\Models\OrgCompany;
use App\Models\OrgCustomer;
use App\Models\OrgSale;
use App\Models\OrgService;
use App\Models\OrgServiceOrder;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas necesarias.
beforeEach(function () {
    config(['activitylog.enabled' => false]);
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
    $table('org_companies', ['uid', 'name']);
    $table('org_service_categories', ['name', 'slug', 'icon'], ['org_company_id']);
    $table('org_services', ['uid', 'name', 'cover_image_url'], ['org_company_id', 'org_service_category_id']);
    $table('org_customers', ['uid', 'email'], ['org_company_id', 'user_id']);
    $table('org_sales', ['uid', 'product_name', 'payment_status', 'customer_state', 'commission_status'],
        ['org_company_id', 'org_customer_id', 'org_service_id', 'seller_id'],
        fn (Blueprint $t) => $t->decimal('total_amount', 10, 2));
    $table('org_service_orders', ['uid', 'status', 'metadata'],
        ['org_company_id', 'org_sale_id', 'org_service_id', 'org_customer_id', 'assigned_to']);

    [$this->ana, $this->luis] = User::withoutEvents(fn () => [
        User::forceCreate(['name' => 'Ana', 'email' => 'ana@cliente.test']),
        User::forceCreate(['name' => 'Luis', 'email' => 'luis@cliente.test']),
    ]);
    [$this->company, $this->otherCompany] = array_map(function (string $name) {
        $company = (new OrgCompany)->forceFill(['name' => $name]);
        $company->save();

        return $company;
    }, ['YEL', 'Otra']);
    $this->url = "/api/v1/marketplace/{$this->company->uid}/orders";
});

function boughtBy(User $user, OrgCompany $company, array $sale = [], ?string $workStatus = 'pending'): OrgSale
{
    $customer = OrgCustomer::firstOrCreate(['org_company_id' => $company->id, 'user_id' => $user->id], ['email' => $user->email]);
    $service = (new OrgService)->forceFill(['org_company_id' => $company->id, 'name' => 'LLC']);
    $service->save();
    $sale = OrgSale::create([
        'org_company_id' => $company->id, 'org_customer_id' => $customer->id, 'org_service_id' => $service->id,
        'product_name' => 'LLC', 'total_amount' => 1200, 'payment_status' => 'paid', ...$sale,
    ]);
    if ($workStatus) {
        OrgServiceOrder::create([
            'org_company_id' => $company->id, 'org_sale_id' => $sale->id, 'org_service_id' => $service->id,
            'org_customer_id' => $customer->id, 'assigned_to' => 1, 'status' => $workStatus, 'metadata' => ['nota' => 'interna'],
        ]);
    }

    return $sale;
}

it('pide sesión', function () {
    $this->getJson($this->url)->assertUnauthorized();
    $this->getJson("{$this->url}/sls_x")->assertUnauthorized();
});

it('muestra solo los servicios de la persona en esta empresa', function () {
    $mine = boughtBy($this->ana, $this->company, workStatus: 'in_progress');
    boughtBy($this->luis, $this->company);
    boughtBy($this->ana, $this->otherCompany);
    boughtBy($this->ana, $this->company, ['org_service_id' => null, 'product_name' => 'Curso'], null);
    boughtBy($this->ana, $this->company)->delete();
    Sanctum::actingAs($this->ana);

    $this->getJson($this->url)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uid', $mine->uid)
        ->assertJsonPath('data.0.work_status', 'in_progress')
        ->assertJsonPath('data.0.price', '1200.00');
});

it('no expone datos internos', function () {
    boughtBy($this->ana, $this->company, ['seller_id' => $this->luis->id]);
    Sanctum::actingAs($this->ana);

    expect(array_keys($this->getJson($this->url)->json('data.0')))->toBe([
        'uid', 'name', 'price', 'state', 'payment_status', 'work_status', 'purchased_at', 'cover_image_url', 'icon',
    ]);
});

it('conserva el servicio aunque se borre del catálogo o no tenga orden', function () {
    $sale = boughtBy($this->ana, $this->company, ['payment_status' => 'pending'], null);
    $sale->service->delete();
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/{$sale->uid}")->assertOk()
        ->assertJsonPath('data.name', 'LLC')
        ->assertJsonPath('data.payment_status', 'pending')
        ->assertJsonPath('data.work_status', null);
});

it('no abre el servicio de otra persona ni uno que no existe', function () {
    $sale = boughtBy($this->luis, $this->company);
    Sanctum::actingAs($this->ana);

    $this->getJson("{$this->url}/{$sale->uid}")->assertNotFound();
    $this->getJson("{$this->url}/sls_nada")->assertNotFound();
});

it('pagina del más reciente al más antiguo', function () {
    foreach (range(1, 12) as $day) {
        $this->travelTo("2026-12-{$day}");
        $last = boughtBy($this->ana, $this->company);
    }
    Sanctum::actingAs($this->ana);

    $this->getJson($this->url)->assertJsonCount(10, 'data')->assertJsonPath('data.0.uid', $last->uid)->assertJsonPath('meta.last_page', 2);
    $this->getJson("{$this->url}?page=2")->assertJsonCount(2, 'data');
});
