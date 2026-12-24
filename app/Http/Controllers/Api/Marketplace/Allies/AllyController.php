<?php

namespace App\Http\Controllers\Api\Marketplace\Allies;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\Allies\SubmitAllyRequest;
use App\Http\Resources\Marketplace\Allies\AllyResource;
use App\Models\OrgCompany;
use App\Services\Allies\AllyRequestService;
use App\Services\Allies\AllyService;

/** Servicios de aliados en la tienda. No requiere sesión. */
class AllyController extends Controller
{
    public function __construct(
        private readonly AllyService $allies,
        private readonly AllyRequestService $requests,
    ) {}

    public function index(string $companyUid)
    {
        return AllyResource::collection($this->allies->published($this->company($companyUid)));
    }

    public function store(string $companyUid, string $allyUid, SubmitAllyRequest $request)
    {
        $company = $this->company($companyUid);
        $ally = $this->allies->published($company)->firstWhere('uid', $allyUid) ?? abort(404);
        $this->requests->submit($company, $ally, $request->validated());

        return response()->json(['message' => 'Solicitud recibida.'], 201);
    }

    private function company(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }
}
