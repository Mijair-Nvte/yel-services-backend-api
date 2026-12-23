<?php

namespace App\Http\Controllers\Api;

use App\Exports\SalesExport;
use App\Http\Controllers\Concerns\AuthorizesWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\ListSalesRequest;
use App\Http\Requests\Sales\UpdateSaleRequest;
use App\Http\Resources\Sales\SaleResource;
use App\Models\OrgCompany;
use App\Models\OrgSale;
use App\Services\Sales\SaleService;
use Illuminate\Http\Request;

/** Sección "Ventas" del dashboard. Ver exige `view_sales`; lo demás, `manage_sales` (en las rutas). */
class SalesController extends Controller
{
    use AuthorizesWorkspace;

    public function __construct(private readonly SaleService $sales) {}

    public function index(ListSalesRequest $request, string $uid)
    {
        return SaleResource::collection($this->sales->list($this->company($uid), $request->validated()));
    }

    public function summary(ListSalesRequest $request, string $uid)
    {
        return response()->json(['data' => $this->sales->summary($this->company($uid), $request->validated())]);
    }

    public function options(string $uid)
    {
        return response()->json(['data' => $this->sales->options($this->company($uid))]);
    }

    /** Excel o PDF de lo que muestran los filtros, no solo de la página visible. */
    public function export(ListSalesRequest $request, string $uid)
    {
        $company = $this->company($uid);

        return (new SalesExport($company, $this->sales->query($company, $request->validated())))
            ->download($request->validated('format') ?? 'xlsx');
    }

    /** Cómo quedaría la comisión antes de guardar otro monto u otro vendedor. */
    public function commissionPreview(Request $request, string $uid, int $saleId)
    {
        $validated = $request->validate([
            'total_amount' => ['required', 'numeric', 'between:0,99999999.99'],
            'seller_id' => ['nullable', 'integer'],
        ]);
        $company = $this->company($uid);
        $sale = $this->sale($company, $saleId);
        $before = (float) $sale->commission_amount;
        $sellerId = isset($validated['seller_id']) ? (int) $validated['seller_id'] : null;
        $after = $this->sales->preview($company, $sale, (float) $validated['total_amount'], $sellerId);

        return response()->json(['data' => [
            'before' => $before,
            'amount' => (float) $after->commission_amount,
            'percentage' => $after->commission_percentage !== null ? (float) $after->commission_percentage : null,
            'status' => $after->commission_status,
        ]]);
    }

    public function update(UpdateSaleRequest $request, string $uid, int $saleId)
    {
        $company = $this->company($uid);
        $data = $request->validated();
        $data['seller_id'] = isset($data['seller_id']) ? (int) $data['seller_id'] : null;

        return (new SaleResource($this->sales->update($company, $this->sale($company, $saleId), $data)))
            ->additional(['message' => 'Venta actualizada.']);
    }

    public function destroy(string $uid, int $saleId)
    {
        $this->sale($this->company($uid), $saleId)->delete();

        return response()->json(['message' => 'Venta eliminada.']);
    }

    private function sale(OrgCompany $company, int $saleId): OrgSale
    {
        return OrgSale::with('customer')->where('org_company_id', $company->id)->findOrFail($saleId);
    }

    private function company(string $uid): OrgCompany
    {
        $company = OrgCompany::where('uid', $uid)->firstOrFail();
        $this->authorizeWorkspace($company);

        return $company;
    }
}
