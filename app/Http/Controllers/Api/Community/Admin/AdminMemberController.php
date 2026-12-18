<?php

namespace App\Http\Controllers\Api\Community\Admin;

use App\Enums\Community\MemberRole;
use App\Enums\Community\MemberStatus;
use App\Models\CommunityMember;
use App\Models\User;
use App\Services\Community\CommunityMembershipService;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminMemberController extends AdminCommunityController
{
    public function __construct(
        private CommunityPresenter $presenter,
        private CommunityMembershipService $memberships,
    ) {}

    /** Miembros por estado: ?status=active|pending|banned, con búsqueda por nombre o correo. */
    public function index(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(MemberStatus::class)->except([MemberStatus::Left])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $page = $group->members()
            ->where('status', $filters['status'] ?? MemberStatus::Active)
            ->whereHas('user', function ($user) use ($filters) {
                if ($search = $filters['search'] ?? null) {
                    $term = '%'.addcslashes($search, '%_\\').'%';
                    $user->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term));
                }
            })
            ->with('user.profile')
            ->orderBy('id')
            ->paginate(30);

        return response()->json([
            'data' => $page->getCollection()->map($this->presenter->member(...)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Agregar a alguien de la empresa directamente (por ejemplo, otro administrador). */
    public function store(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'role' => ['required', Rule::enum(MemberRole::class)],
        ]);

        $user = User::find($data['user_id']);
        abort_unless($user && $this->memberships->belongsToCompany($user, $group->company), 422, 'Esta persona no pertenece a la empresa.');

        return $this->respond($this->memberships->add($group, $user, MemberRole::from($data['role'])), 201);
    }

    /** Rol, permisos individuales y silencio. En can_post / can_comment, null vuelve a la regla del grupo. */
    public function update(Request $request, string $uid, string $groupUid, int $memberId): JsonResponse
    {
        $member = $this->findMember($this->findGroup($uid, $groupUid), $memberId);
        abort_unless($member->status === MemberStatus::Active, 422, 'Esta persona no es miembro activo del grupo.');

        $member->update($request->validate([
            'role' => ['sometimes', Rule::enum(MemberRole::class)],
            'can_post' => ['sometimes', 'nullable', 'boolean'],
            'can_comment' => ['sometimes', 'nullable', 'boolean'],
            'muted_until' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]));

        return $this->respond($member);
    }

    /** Aceptar, rechazar, sacar, bloquear o desbloquear. */
    public function action(string $uid, string $groupUid, int $memberId, string $action): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $member = $this->findMember($group, $memberId);

        return $this->respond(match ($action) {
            'approve' => $this->memberships->approve($group, $member),
            'reject' => $this->memberships->reject($group, $member),
            'remove' => $this->memberships->remove($group, $member),
            'ban' => $this->memberships->ban($group, $member),
            'unban' => $this->memberships->unban($group, $member),
        });
    }

    private function respond(CommunityMember $member, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->presenter->member($member->load('user.profile'))], $status);
    }
}
