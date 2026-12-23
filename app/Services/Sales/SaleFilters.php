<?php

namespace App\Services\Sales;

use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\OrgSale;
use App\Models\OrgSellerType;
use Illuminate\Database\Eloquent\Builder;

/** Consulta base y filtros que comparten Ventas y Comisiones. Las dos leen `org_sales`. */
class SaleFilters
{
    /** @param  array{search?: ?string, seller_id?: ?int}  $filters */
    public function sales(OrgCompany $company, array $filters): Builder
    {
        return OrgSale::where('org_sales.org_company_id', $company->id)
            ->when($filters['seller_id'] ?? null, fn (Builder $query, int $id) => $query->where('seller_id', $id))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $this->search($query, $search));
    }

    public function ofSellerType(Builder $sales, OrgCompany $company, string $slug): Builder
    {
        $internal = OrgCompanyPartner::where('org_company_id', $company->id)
            ->whereHas('sellerType', fn (Builder $type) => $type->where('slug', OrgSellerType::INTERNAL))
            ->select('user_id');

        // Sin tipo asignado se trata como externo, igual que en Vendedores.
        return $slug === OrgSellerType::INTERNAL
            ? $sales->whereIn('seller_id', $internal)
            : $sales->whereNotNull('seller_id')->whereNotIn('seller_id', $internal);
    }

    /** Cada palabra debe aparecer en algún dato, así "Ana López" encuentra nombre y apellido. */
    private function search(Builder $sales, string $search): Builder
    {
        foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $anyOf = fn (Builder $query, array $columns) => $query->where(
                fn (Builder $query) => array_map(fn (string $column) => $query->orWhere($column, 'like', $like), $columns)
            );

            $sales->where(fn (Builder $query) => $query
                ->where('product_name', 'like', $like)
                ->orWhere('uid', 'like', $like)
                ->orWhereHas('customer', fn (Builder $customer) => $anyOf($customer, ['first_name', 'last_name', 'email', 'phone']))
                ->orWhereHas('seller', fn (Builder $seller) => $anyOf($seller, ['name', 'email'])));
        }

        return $sales;
    }
}
