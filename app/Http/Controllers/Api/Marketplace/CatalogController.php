<?php

namespace App\Http\Controllers\Api\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Resources\Marketplace\CategoryResource;
use App\Http\Resources\Marketplace\ServiceResource;
use App\Models\OrgCompany;
use App\Services\Marketplace\CatalogService;

/**
 * Catálogo público de la tienda (yel-market). No requiere sesión.
 */
class CatalogController extends Controller
{
    private const BEST_SELLERS_LIMIT = 5;

    public function __construct(private readonly CatalogService $catalog) {}

    public function categories(string $companyUid)
    {
        return CategoryResource::collection($this->catalog->categories($this->company($companyUid)));
    }

    public function services(string $companyUid)
    {
        return ServiceResource::collection($this->catalog->services($this->company($companyUid)));
    }

    public function bestSellers(string $companyUid)
    {
        return ServiceResource::collection(
            $this->catalog->bestSellers($this->company($companyUid), self::BEST_SELLERS_LIMIT)
        );
    }

    private function company(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }
}
