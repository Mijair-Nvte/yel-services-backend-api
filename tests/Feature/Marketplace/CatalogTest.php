<?php

use App\Models\OrgCompany;
use App\Models\OrgSale;
use App\Models\OrgService;
use App\Models\OrgServiceCategory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Las migraciones del proyecto usan SQL propio de MySQL; aquí solo se crean las tablas del catálogo.
beforeEach(function () {
    Schema::create('org_companies', function (Blueprint $table) {
        $table->id();
        $table->string('uid');
        $table->string('name');
        $table->timestamps();
        $table->softDeletes();
    });
    (require database_path('migrations/2026_12_21_100000_create_org_service_categories_table.php'))->up();
    Schema::create('org_services', function (Blueprint $table) {
        $table->id();
        $table->string('uid');
        $table->foreignId('org_company_id');
        $table->foreignId('org_service_category_id')->nullable();
        $table->string('name');
        $table->text('description')->nullable();
        $table->string('cover_image')->nullable();
        $table->string('stripe_price_id')->nullable();
        $table->decimal('price', 10, 2)->nullable();
        $table->boolean('is_active')->default(true);
        $table->timestamps();
        $table->softDeletes();
    });
    Schema::create('org_sales', function (Blueprint $table) {
        $table->id();
        $table->string('uid');
        $table->foreignId('org_company_id');
        $table->foreignId('org_service_id')->nullable();
        $table->string('payment_status');
        $table->timestamps();
        $table->softDeletes();
    });

    $this->travelTo('2026-12-15 12:00:00');
    $this->company = OrgCompany::create(['name' => 'YEL']);
    $this->url = "/api/v1/marketplace/{$this->company->uid}";
});

function publishService(OrgCompany $company, string $name, array $extra = []): OrgService
{
    $service = new OrgService;
    $service->forceFill(['org_company_id' => $company->id, 'name' => $name, ...$extra])->save();

    return $service;
}

function sell(OrgService $service, int $times, string $status = 'paid', string $date = '2026-12-10'): void
{
    for ($i = 0; $i < $times; $i++) {
        (new OrgSale)->forceFill([
            'org_company_id' => $service->org_company_id,
            'org_service_id' => $service->id,
            'payment_status' => $status,
            'created_at' => $date,
        ])->save();
    }
}

it('publica solo servicios activos de la empresa y no expone datos internos', function () {
    $category = OrgServiceCategory::create(['org_company_id' => $this->company->id, 'name' => 'Marketing', 'slug' => 'marketing']);
    publishService($this->company, 'Logo', ['price' => 99, 'stripe_price_id' => 'price_x', 'org_service_category_id' => $category->id]);
    publishService($this->company, 'Sin categoría');
    publishService($this->company, 'Oculto', ['is_active' => false]);
    publishService(OrgCompany::create(['name' => 'Otra']), 'Ajeno');

    $response = $this->getJson("{$this->url}/services")->assertOk();

    expect($response->json('data.*.name'))->toBe(['Logo', 'Sin categoría'])
        ->and($response->json('data.0.category.slug'))->toBe('marketing')
        ->and($response->json('data.1.category'))->toBeNull()
        ->and(array_keys($response->json('data.0')))->toBe(['uid', 'name', 'description', 'price', 'unavailable_states', 'cover_image_url', 'category']);
});

it('ordena los más pedidos por ventas pagadas del mes y completa con el histórico', function () {
    $history = publishService($this->company, 'Histórico');
    $month = publishService($this->company, 'Del mes');
    $pending = publishService($this->company, 'A sin pagar');
    sell($history, 5, date: '2026-11-20');
    sell($month, 1);
    sell($pending, 9, 'pending');

    expect($this->getJson("{$this->url}/services/best-sellers")->assertOk()->json('data.*.name'))
        ->toBe(['Del mes', 'Histórico', 'A sin pagar']);
});

it('entrega ocho servicios en los más pedidos', function () {
    foreach (range(1, 10) as $number) {
        publishService($this->company, "Servicio {$number}");
    }

    $this->getJson("{$this->url}/services/best-sellers")->assertOk()->assertJsonCount(8, 'data');
});

it('lista las categorías activas con su número de servicios publicados', function () {
    $marketing = OrgServiceCategory::create(['org_company_id' => $this->company->id, 'name' => 'Marketing', 'slug' => 'marketing', 'sort_order' => 2]);
    OrgServiceCategory::create(['org_company_id' => $this->company->id, 'name' => 'Seguros', 'slug' => 'seguros', 'sort_order' => 1]);
    OrgServiceCategory::create(['org_company_id' => $this->company->id, 'name' => 'Oculta', 'slug' => 'oculta', 'is_active' => false]);
    publishService($this->company, 'Logo', ['org_service_category_id' => $marketing->id]);
    publishService($this->company, 'Oculto', ['org_service_category_id' => $marketing->id, 'is_active' => false]);

    $categories = $this->getJson("{$this->url}/categories")->assertOk()->json('data');

    expect(array_column($categories, 'services_count', 'slug'))->toBe(['seguros' => 0, 'marketing' => 1]);
});

it('responde 404 si la empresa no existe', function () {
    $this->getJson('/api/v1/marketplace/wsk_nada/services')->assertNotFound();
});
