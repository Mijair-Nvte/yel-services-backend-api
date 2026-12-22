<?php

namespace App\Services\Marketplace;

use App\Models\OrgCompany;
use App\Models\OrgService;
use App\Models\OrgServiceCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CatalogService
{
    /** Categorías activas, con el número de servicios publicados en cada una. */
    public function categories(OrgCompany $company): Collection
    {
        return OrgServiceCategory::where('org_company_id', $company->id)
            ->where('is_active', true)
            ->withCount(['services' => fn (Builder $query) => $query->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    public function services(OrgCompany $company): Collection
    {
        return $this->published($company)->orderBy('name')->get();
    }

    /**
     * Más vendidos del mes. Si no alcanzan, completa con los más vendidos
     * de siempre y después por nombre. Solo cuentan las ventas pagadas.
     */
    public function bestSellers(OrgCompany $company, int $limit): Collection
    {
        $paid = fn (Builder $query) => $query->where('payment_status', 'paid');

        return $this->published($company)
            ->withCount([
                'sales as month_sales_count' => fn (Builder $query) => $paid($query)
                    ->where('created_at', '>=', now()->startOfMonth()),
                'sales as total_sales_count' => $paid,
            ])
            ->orderByDesc('month_sales_count')
            ->orderByDesc('total_sales_count')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    private function published(OrgCompany $company): Builder
    {
        return OrgService::with(['category' => fn ($query) => $query->where('is_active', true)])
            ->where('org_company_id', $company->id)
            ->where('is_active', true);
    }
}
