<?php

namespace App\Http\Controllers\Api\Allies;

use App\Enums\AllyRequestStatus;
use App\Http\Controllers\Concerns\AuthorizesWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Resources\Allies\AllyRequestResource;
use App\Models\OrgAllyRequest;
use App\Models\OrgCompany;
use App\Services\Allies\AllyRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Solicitudes enviadas a los aliados. Ver exige `view_allies`; dar seguimiento, `manage_allies`. */
class AllyRequestController extends Controller
{
    use AuthorizesWorkspace;

    public function __construct(private readonly AllyRequestService $requests) {}

    public function index(Request $request, string $uid)
    {
        $company = $this->company($uid);
        $filters = $request->validate([
            'ally' => ['nullable', 'string'],
            'status' => ['nullable', Rule::enum(AllyRequestStatus::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        return AllyRequestResource::collection($this->requests->paginate($company, $filters))
            ->additional(['counts' => $this->requests->counts($company, $filters)]);
    }

    public function update(Request $request, string $uid, string $requestUid)
    {
        $allyRequest = OrgAllyRequest::where('org_company_id', $this->company($uid)->id)->where('uid', $requestUid)->firstOrFail();
        $allyRequest->update($request->validate([
            'status' => ['required', Rule::enum(AllyRequestStatus::class)],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]));

        return new AllyRequestResource($allyRequest->load('ally:id,uid,topic'));
    }

    private function company(string $uid): OrgCompany
    {
        $company = OrgCompany::where('uid', $uid)->firstOrFail();
        $this->authorizeWorkspace($company);

        return $company;
    }
}
