<?php

namespace App\Http\Controllers\Api\Community;

use App\Enums\Community\JoinPolicy;
use App\Enums\Community\MemberStatus;
use App\Models\CommunityGroup;
use App\Models\CommunityMember;
use App\Services\Community\CommunityMembershipService;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GroupController extends CommunityController
{
    public function __construct(
        private CommunityPresenter $presenter,
        private CommunityMembershipService $memberships,
    ) {}

    /** Grupos disponibles. Con ?mine=1, solo en los que ya estoy. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['mine' => ['nullable', 'boolean']]);

        $memberships = CommunityMember::where('org_company_id', $this->company($request)->id)
            ->where('user_id', $request->user()->id)
            ->get()
            ->keyBy('community_group_id');

        $joined = $memberships->where('status', MemberStatus::Active)->keys();
        $banned = $memberships->where('status', MemberStatus::Banned)->keys();

        $groups = CommunityGroup::where('org_company_id', $this->company($request)->id)
            ->where('is_active', true)
            ->whereNotIn('id', $banned)
            ->when(
                $request->boolean('mine'),
                fn ($query) => $query->whereIn('id', $joined)->orderByDesc('last_post_at'),
                fn ($query) => $query->where(fn ($q) => $q->where('join_policy', '!=', JoinPolicy::Invite)->orWhereIn('id', $joined)),
            )
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $groups->map(fn (CommunityGroup $group) => $this->presenter->groupFor($group, $memberships->get($group->id))),
        ]);
    }

    public function show(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        return $this->respond($request, $this->findGroup($request, $groupUid));
    }

    /** Unirme, o solicitar acceso si el grupo pide aprobación. */
    public function join(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($request, $groupUid);
        $this->memberships->join($group, $request->user());

        return $this->respond($request, $group->refresh());
    }

    /** Salir del grupo o cancelar mi solicitud. */
    public function leave(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($request, $groupUid);
        $this->memberships->leave($group, $request->user());

        return $this->respond($request, $group->refresh());
    }

    public function read(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        $this->member($request, $this->findGroup($request, $groupUid))->update(['last_read_at' => now()]);

        return response()->json(['success' => true]);
    }

    private function respond(Request $request, CommunityGroup $group): JsonResponse
    {
        $member = $group->members()->where('user_id', $request->user()->id)->first();

        // Un grupo por invitación no existe para quien no está en él
        abort_if($group->join_policy === JoinPolicy::Invite && $member?->status !== MemberStatus::Active, 404);

        return response()->json(['data' => $this->presenter->groupFor($group, $member)]);
    }
}
