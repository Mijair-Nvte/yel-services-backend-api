<?php

namespace App\Http\Controllers\Api\Marketplace\Insurance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\Insurance\InsuranceRequest;
use App\Http\Resources\Marketplace\Insurance\InsuranceResource;
use App\Models\OrgCompany;
use App\Models\OrgInsuranceApplication;
use App\Services\Marketplace\Insurance\InsuranceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "Mis seguros" del portal: solicitudes propias y de personas referidas.
 */
class InsuranceController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private readonly InsuranceService $insurance) {}

    /** Lo que el formulario necesita para mostrarse. */
    public function options()
    {
        return response()->json(['data' => [
            'types' => collect(config('marketplace.insurance.types'))
                ->map(fn (string $label, string $value) => compact('value', 'label'))
                ->values(),
            'commission' => config('marketplace.insurance.commission'),
        ]]);
    }

    public function index(string $companyUid, Request $request)
    {
        $filters = $request->validate(['purpose' => ['nullable', Rule::in(OrgInsuranceApplication::PURPOSES)]]);

        return InsuranceResource::collection(
            $this->insurance
                ->paginate($this->company($companyUid), $request->user(), $filters['purpose'] ?? null, self::PER_PAGE)
                ->withQueryString()
        );
    }

    /** Ganancias por personas referidas. */
    public function summary(string $companyUid, Request $request)
    {
        return response()->json([
            'data' => $this->insurance->referralSummary($this->company($companyUid), $request->user()),
        ]);
    }

    public function show(string $companyUid, string $applicationUid, Request $request)
    {
        return InsuranceResource::make(
            $this->insurance->findOrFail($this->company($companyUid), $request->user(), $applicationUid)
        );
    }

    public function store(string $companyUid, InsuranceRequest $request)
    {
        $application = $this->insurance->submit($this->company($companyUid), $request->user(), $request->validated());

        return InsuranceResource::make($application)->response()->setStatusCode(201);
    }

    private function company(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }
}
