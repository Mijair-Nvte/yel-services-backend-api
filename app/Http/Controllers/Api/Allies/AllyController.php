<?php

namespace App\Http\Controllers\Api\Allies;

use App\Http\Controllers\Concerns\AuthorizesWorkspace;
use App\Http\Controllers\Controller;
use App\Http\Requests\Allies\AllyRequest;
use App\Http\Resources\Allies\AllyResource;
use App\Models\OrgAlly;
use App\Models\OrgCompany;
use App\Services\Allies\AllyService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Sección "Aliados" del dashboard. Ver exige `view_allies`; cambiar, `manage_allies` (en las rutas). */
class AllyController extends Controller
{
    use AuthorizesWorkspace;

    public function __construct(private readonly AllyService $allies) {}

    public function index(string $uid)
    {
        return AllyResource::collection($this->allies->list($this->company($uid)));
    }

    /** Personas que pueden recibir los avisos internos. */
    public function recipients(string $uid)
    {
        return response()->json([
            'data' => $this->allies->authorizedUsers($this->company($uid))->map->only(['id', 'name', 'email']),
        ]);
    }

    public function store(AllyRequest $request, string $uid)
    {
        return $this->save($request, $this->company($uid), new OrgAlly)->response()->setStatusCode(201);
    }

    public function update(AllyRequest $request, string $uid, string $allyUid)
    {
        $company = $this->company($uid);

        return $this->save($request, $company, $this->ally($company, $allyUid));
    }

    public function updateLogo(Request $request, string $uid, string $allyUid)
    {
        $ally = $this->ally($this->company($uid), $allyUid);
        $request->validate(['logo' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048']]);

        return response()->json(['data' => ['logo_url' => $this->allies->replaceLogo($ally, $request->file('logo'))->logo_url]]);
    }

    public function destroyLogo(string $uid, string $allyUid)
    {
        $this->allies->replaceLogo($this->ally($this->company($uid), $allyUid), null);

        return response()->json(['data' => ['logo_url' => null]]);
    }

    private function save(AllyRequest $request, OrgCompany $company, OrgAlly $ally): AllyResource
    {
        $data = $request->validated();

        // Se conserva a quien ya estaba, aunque haya perdido el permiso: al enviar se vuelve a revisar.
        $allowed = $this->allies->authorizedUsers($company)->modelKeys();
        $current = $ally->exists ? $ally->recipients()->pluck('users.id')->all() : [];
        if (array_diff($data['recipient_ids'], $allowed, $current)) {
            throw ValidationException::withMessages(['recipient_ids' => 'Solo puede recibir avisos quien tiene permiso para ver aliados.']);
        }

        return new AllyResource($this->allies->save($company, $ally, $data));
    }

    private function ally(OrgCompany $company, string $uid): OrgAlly
    {
        return OrgAlly::where('org_company_id', $company->id)->where('uid', $uid)->firstOrFail();
    }

    private function company(string $uid): OrgCompany
    {
        $company = OrgCompany::where('uid', $uid)->firstOrFail();
        $this->authorizeWorkspace($company);

        return $company;
    }
}
