<?php

namespace App\Services\Marketplace;

use App\Models\OrgCompany;
use App\Models\OrgSale;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Servicios que compró una persona, en la tienda o en las plataformas anteriores.
 * El pago sale de org_sales y el avance, de org_service_orders.
 */
class OrderService
{
    public function paginate(OrgCompany $company, User $user, int $perPage): LengthAwarePaginator
    {
        return $this->ordersOf($company, $user)->latest()->latest('id')->paginate($perPage);
    }

    public function findOrFail(OrgCompany $company, User $user, string $uid): OrgSale
    {
        return $this->ordersOf($company, $user)->where('uid', $uid)->firstOrFail();
    }

    private function ordersOf(OrgCompany $company, User $user): Builder
    {
        return OrgSale::query()
            ->where('org_company_id', $company->id)
            // Sin servicio son referidos, formularios o cursos: no tienen un trabajo que seguir.
            ->whereNotNull('org_service_id')
            ->whereHas('customer', fn (Builder $customer) => $customer->where('user_id', $user->id))
            ->with(['service.category', 'serviceOrder']);
    }
}
