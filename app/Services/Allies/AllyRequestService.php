<?php

namespace App\Services\Allies;

use App\Enums\AllyRequestStatus;
use App\Mail\Allies\AllyRequestReceivedMail;
use App\Mail\Allies\TeamAllyRequestMail;
use App\Models\OrgAlly;
use App\Models\OrgAllyRequest;
use App\Models\OrgCompany;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Solicitudes de clientes: se guardan, se avisan al aliado y el equipo les da seguimiento. */
class AllyRequestService
{
    /** Enviar dos veces lo mismo en este tiempo cuenta como una sola solicitud. */
    private const DUPLICATE_MINUTES = 10;

    public function __construct(private readonly AllyService $allies) {}

    /** @param  array<string, mixed>  $data  Datos validados por SubmitAllyRequest. */
    public function submit(OrgCompany $company, OrgAlly $ally, array $data): OrgAllyRequest
    {
        // Lo aceptado debe ser justo lo que hoy está publicado.
        if ((int) $data['terms_version'] !== $ally->terms_version) {
            throw ValidationException::withMessages(['terms_version' => 'Los términos cambiaron. Léelos de nuevo antes de enviar.']);
        }

        $service = $ally->services->firstWhere('uid', $data['service_uid'])
            ?? throw ValidationException::withMessages(['service_uid' => 'Este servicio ya no está disponible.']);
        $contact = [...Arr::only($data, ['name', 'phone', 'state']), 'email' => mb_strtolower($data['email'])];

        // El candado evita dos solicitudes iguales si la persona presiona el botón dos veces.
        return Cache::lock("ally-request:{$ally->id}:".sha1($contact['email'].$service->uid), 10)->block(5, function () use ($company, $ally, $service, $contact) {
            $repeated = $ally->requests()
                ->where('email', $contact['email'])
                ->where('service_name', $service->name)
                ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_MINUTES))
                ->first();
            if ($repeated) {
                return $repeated;
            }

            $request = OrgAllyRequest::create([
                ...$contact,
                'org_company_id' => $company->id,
                'org_ally_id' => $ally->id,
                'ally_name' => $ally->name,
                'service_name' => $service->name,
                'terms_accepted_at' => now(),
                'terms_version' => $ally->terms_version,
                'accepted_disclosure' => $ally->disclosure,
                'accepted_terms' => $ally->terms,
            ]);
            $this->notify($company, $ally, $request);

            return $request;
        });
    }

    /** @param  array{ally?: ?string, status?: ?string, search?: ?string, per_page?: ?int}  $filters */
    public function paginate(OrgCompany $company, array $filters): LengthAwarePaginator
    {
        return $this->filtered($company, $filters)
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->with('ally:id,uid,topic')
            ->latest()->latest('id')
            ->paginate($filters['per_page'] ?? 20);
    }

    /** @return array<string, int> Cuántas hay en cada pestaña, con los mismos filtros de la lista. */
    public function counts(OrgCompany $company, array $filters): array
    {
        $totals = $this->filtered($company, $filters)->toBase()
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return [
            'all' => (int) $totals->sum(),
            ...collect(AllyRequestStatus::cases())
                ->mapWithKeys(fn (AllyRequestStatus $status) => [$status->value => (int) ($totals[$status->value] ?? 0)]),
        ];
    }

    private function filtered(OrgCompany $company, array $filters): Builder
    {
        return OrgAllyRequest::where('org_company_id', $company->id)
            ->when($filters['ally'] ?? null, fn (Builder $query, string $uid) => $query->whereRelation('ally', 'uid', $uid))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query->whereAny(['name', 'email', 'phone', 'service_name'], 'like', "%{$search}%")
            ));
    }

    /** Dos avisos separados: el aliado recibe el contacto; el equipo, solo un enlace al dashboard. */
    private function notify(OrgCompany $company, OrgAlly $ally, OrgAllyRequest $request): void
    {
        if ($ally->notification_emails) {
            Mail::to($ally->notification_emails)->queue(new AllyRequestReceivedMail($request));
        }

        // Quien perdió el permiso deja de recibirlo, aunque siga en la lista.
        $recipientIds = $ally->recipients()->pluck('users.id');
        if ($recipientIds->isEmpty()) {
            return;
        }
        foreach ($this->allies->authorizedUsers($company)->whereIn('id', $recipientIds) as $user) {
            Mail::to($user->email)->queue(new TeamAllyRequestMail($request));
        }
    }
}
