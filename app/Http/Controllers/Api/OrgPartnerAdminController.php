<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Concerns\AuthorizesWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Partner\ListSellersRequest;
use App\Http\Requests\Partner\UpdateSellerRequest;
use App\Http\Resources\Partner\SellerDetailResource;
use App\Http\Resources\Partner\SellerResource;
use App\Models\OrgCompany;
use App\Models\OrgCompanyPartner;
use App\Models\User;
use App\Services\Partner\SellerManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Gestión de vendedores" del dashboard. Ver exige `view_sales`; lo demás, `manage_sales` (en las rutas).
 */
class OrgPartnerAdminController extends Controller
{
    use AuthorizesWorkspace;

    public function __construct(private readonly SellerManagementService $sellers) {}

    public function index(ListSellersRequest $request, string $uid)
    {
        $company = $this->company($uid);

        return SellerResource::collection($this->sellers->list($company, $request->validated()))
            ->additional(['counts' => $this->sellers->counts($company)]);
    }

    /** Usuarios de la empresa que se pueden asignar como vendedores internos. */
    public function candidates(string $uid)
    {
        return response()->json(['data' => $this->sellers->candidates($this->company($uid))]);
    }

    public function show(string $uid, int $partnerId)
    {
        return new SellerDetailResource($this->seller($uid, $partnerId));
    }

    public function storeInternal(Request $request, string $uid)
    {
        $validated = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $seller = $this->sellers->assignInternal($this->company($uid), User::findOrFail($validated['user_id']));

        return $this->changed('Vendedor interno asignado.', $seller, 201);
    }

    /** Cambia el tipo (interno o externo) o el estado (activo o suspendido). */
    public function update(UpdateSellerRequest $request, string $uid, int $partnerId)
    {
        $seller = $this->seller($uid, $partnerId);

        return $this->changed('Vendedor actualizado.', match (true) {
            $request->filled('type') => $this->sellers->changeType($seller, $request->validated('type')),
            $request->validated('status') === 'suspended' => $this->sellers->suspend($seller),
            default => $this->sellers->approve($seller),
        });
    }

    public function approve(string $uid, int $partnerId)
    {
        return $this->changed('Vendedor aprobado.', $this->sellers->approve($this->seller($uid, $partnerId)));
    }

    public function reject(string $uid, int $partnerId)
    {
        return $this->changed('Solicitud rechazada.', $this->sellers->reject($this->seller($uid, $partnerId)));
    }

    private function changed(string $message, OrgCompanyPartner $seller, int $status = 200): JsonResponse
    {
        $seller->loadMissing(['user:id,name,email', 'sellerType']);

        return response()->json(['success' => true, 'message' => $message, 'data' => new SellerResource($seller)], $status);
    }

    private function seller(string $uid, int $partnerId): OrgCompanyPartner
    {
        return OrgCompanyPartner::with(['user:id,name,email', 'sellerType'])
            ->where('org_company_id', $this->company($uid)->id)
            ->findOrFail($partnerId);
    }

    private function company(string $uid): OrgCompany
    {
        $company = OrgCompany::where('uid', $uid)->firstOrFail();
        $this->authorizeWorkspace($company);

        return $company;
    }
}
