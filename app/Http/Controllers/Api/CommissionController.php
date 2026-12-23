<?php

namespace App\Http\Controllers\Api;

use App\Exports\CommissionsExport;
use App\Http\Controllers\Concerns\AuthorizesWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sales\ListCommissionsRequest;
use App\Http\Requests\Sales\UpdateCommissionRequest;
use App\Http\Resources\Sales\CommissionResource;
use App\Models\OrgCompany;
use App\Models\OrgSale;
use App\Services\Sales\CommissionService;
use Illuminate\Http\Request;

/** Sección "Comisiones" del dashboard. Ver exige `view_sales`; lo demás, `manage_sales` (en las rutas). */
class CommissionController extends Controller
{
    use AuthorizesWorkspace;

    private const IDS = [
        'sale_ids' => ['required', 'array', 'min:1', 'max:200'],
        'sale_ids.*' => ['integer', 'distinct'],
    ];

    public function __construct(private readonly CommissionService $commissions) {}

    public function index(ListCommissionsRequest $request, string $uid)
    {
        return CommissionResource::collection($this->commissions->list($this->company($uid), $request->validated()));
    }

    public function summary(ListCommissionsRequest $request, string $uid)
    {
        return response()->json(['data' => $this->commissions->summary($this->company($uid), $request->validated())]);
    }

    public function topSellers(Request $request, string $uid)
    {
        $validated = $request->validate(['period' => ['nullable', 'in:month,year,all']]);

        return response()->json(['data' => $this->commissions->topSellers($this->company($uid), $validated['period'] ?? 'month')]);
    }

    public function export(ListCommissionsRequest $request, string $uid)
    {
        $company = $this->company($uid);

        return (new CommissionsExport($company, $this->commissions->query($company, $request->validated())))
            ->download($request->validated('format') ?? 'xlsx');
    }

    public function update(UpdateCommissionRequest $request, string $uid, int $saleId)
    {
        $sale = OrgSale::where('org_company_id', $this->company($uid)->id)->findOrFail($saleId);

        return (new CommissionResource($this->commissions->update($sale, $request->validated())))
            ->additional(['message' => 'Comisión actualizada.']);
    }

    public function pay(Request $request, string $uid)
    {
        $validated = $request->validate([...self::IDS, 'paid_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']]);

        return response()->json(['data' => $this->commissions->pay($this->company($uid), $validated['sale_ids'], $validated['paid_at'])]);
    }

    public function schedule(Request $request, string $uid)
    {
        $validated = $request->validate([...self::IDS, 'date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->commissions->schedule($this->company($uid), $validated['sale_ids'], $validated['date'])]);
    }

    private function company(string $uid): OrgCompany
    {
        $company = OrgCompany::where('uid', $uid)->firstOrFail();
        $this->authorizeWorkspace($company);

        return $company;
    }
}
