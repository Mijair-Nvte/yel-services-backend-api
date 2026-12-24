<?php

namespace App\Services\Allies;

use App\Models\OrgAlly;
use App\Models\OrgCompany;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Alta y edición de aliados desde el dashboard. */
class AllyService
{
    /** @return Collection<int, OrgAlly> */
    public function list(OrgCompany $company): Collection
    {
        return OrgAlly::where('org_company_id', $company->id)
            ->with(['services', 'recipients:id,name,email'])
            ->withCount('requests')
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /** @return Collection<int, OrgAlly> Los que se muestran en la tienda. */
    public function published(OrgCompany $company): Collection
    {
        $active = fn ($query) => $query->where('is_active', true);

        return OrgAlly::where('org_company_id', $company->id)
            ->where('is_active', true)
            ->whereHas('services', $active)
            ->with(['services' => $active])
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /** @param  array<string, mixed>  $data  Datos validados por AllyRequest. */
    public function save(OrgCompany $company, OrgAlly $ally, array $data): OrgAlly
    {
        DB::transaction(function () use ($company, $ally, $data) {
            $ally->fill(Arr::except($data, ['services', 'recipient_ids']));

            if (! $ally->exists) {
                $ally->org_company_id = $company->id;
                // No cambia al editar: así siguen funcionando los enlaces compartidos.
                $ally->slug = $this->availableSlug($company, $data['topic']);
            }

            $ally->save();
            $this->syncServices($ally, $data['services']);
            $ally->recipients()->sync($data['recipient_ids'] ?? []);
        });

        return $ally->load(['services', 'recipients:id,name,email'])->loadCount('requests');
    }

    public function replaceLogo(OrgAlly $ally, ?UploadedFile $file): OrgAlly
    {
        $previous = $ally->logo;
        $ally->update(['logo' => $file?->store('allies', OrgAlly::LOGO_DISK)]);

        if ($previous) {
            Storage::disk(OrgAlly::LOGO_DISK)->delete($previous);
        }

        return $ally;
    }

    /**
     * Personas de la empresa que pueden ver las solicitudes. Solo ellas pueden recibir avisos.
     *
     * @return Collection<int, User>
     */
    public function authorizedUsers(OrgCompany $company): Collection
    {
        setPermissionsTeamId($company->id);

        return User::where('id', $company->owner_id)
            ->orWhereHas('companies', fn ($query) => $query->where('org_company_id', $company->id)->where('is_active', true))
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $user->id === $company->owner_id || $user->can('view_allies'))
            ->values();
    }

    /** @param  array<int, array{uid?: ?string, name: string, description?: ?string, is_active: bool}>  $services */
    private function syncServices(OrgAlly $ally, array $services): void
    {
        $ally->services()->whereNotIn('uid', array_filter(array_column($services, 'uid')))->delete();
        $current = $ally->services()->get()->keyBy('uid');

        foreach ($services as $order => $data) {
            $service = $current->get($data['uid'] ?? '') ?? $ally->services()->make();
            $service->fill([...Arr::only($data, ['name', 'description', 'is_active']), 'sort_order' => $order])->save();
        }
    }

    private function availableSlug(OrgCompany $company, string $topic): string
    {
        $base = Str::slug($topic) ?: 'aliado';
        $taken = OrgAlly::where('org_company_id', $company->id)->where('slug', 'like', "{$base}%")->pluck('slug')->all();

        for ($slug = $base, $number = 2; in_array($slug, $taken, true); $number++) {
            $slug = "{$base}-{$number}";
        }

        return $slug;
    }
}
