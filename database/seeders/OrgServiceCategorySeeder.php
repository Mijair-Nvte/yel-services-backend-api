<?php

namespace Database\Seeders;

use App\Models\OrgCompany;
use App\Models\OrgService;
use App\Models\OrgServiceCategory;
use Illuminate\Database\Seeder;

/**
 * Crea las categorías iniciales de la tienda y clasifica los servicios conocidos.
 * Se puede repetir: no modifica categorías existentes ni servicios ya clasificados.
 */
class OrgServiceCategorySeeder extends Seeder
{
    private const CATEGORIES = [
        ['slug' => 'empresa', 'name' => 'Empresa y LLC', 'icon' => 'company', 'services' => ['CREA TU LLC', 'REGISTRO DE MARCA']],
        ['slug' => 'contabilidad', 'name' => 'Contabilidad y taxes', 'icon' => 'calculator', 'services' => ['QUICKBOOK SET UP']],
        ['slug' => 'marketing', 'name' => 'Marketing', 'icon' => 'megaphone', 'services' => ['ASESORIA MARKETING MARCA', 'IDENTIDAD VISUAL', 'LOGO', 'TRANSFORMA TU ESENCIA DIGITAL']],
        ['slug' => 'propiedades', 'name' => 'Propiedades', 'icon' => 'document', 'services' => ['AFFIDAVIT OF DEATH', 'AFFIDAVIT OF DEATH 2', 'LEASE AGREEMENT', 'TRÁMITE DE TRUST', 'TRANSFER ON DEATH DEED', 'WARRANTY DEED']],
        ['slug' => 'mentoria', 'name' => 'Mentoría', 'icon' => 'people', 'services' => []],
        ['slug' => 'seguros', 'name' => 'Seguros', 'icon' => 'shield', 'services' => []],
        ['slug' => 'herramientas', 'name' => 'Herramientas', 'icon' => 'bars', 'services' => []],
    ];

    public function run(): void
    {
        $companyIds = OrgService::query()->distinct()->pluck('org_company_id');

        foreach (OrgCompany::whereIn('id', $companyIds)->get() as $company) {
            foreach (self::CATEGORIES as $order => $data) {
                $category = OrgServiceCategory::firstOrCreate(
                    ['org_company_id' => $company->id, 'slug' => $data['slug']],
                    ['name' => $data['name'], 'icon' => $data['icon'], 'sort_order' => $order + 1],
                );

                OrgService::where('org_company_id', $company->id)
                    ->whereNull('org_service_category_id')
                    ->whereIn('name', $data['services'])
                    ->update(['org_service_category_id' => $category->id]);
            }
        }
    }
}
