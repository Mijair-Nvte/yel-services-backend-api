<?php

namespace App\Http\Controllers\Api\Community\Admin;

use App\Enums\Community\AccessPolicy;
use App\Enums\Community\JoinPolicy;
use App\Enums\Community\MemberRole;
use App\Enums\Community\MemberStatus;
use App\Enums\Community\ReportStatus;
use App\Models\CommunityGroup;
use App\Services\Community\CommunityMediaService;
use App\Services\Community\CommunityMembershipService;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminGroupController extends AdminCommunityController
{
    public function __construct(
        private CommunityPresenter $presenter,
        private CommunityMembershipService $memberships,
        private CommunityMediaService $media,
    ) {}

    public function index(string $uid): JsonResponse
    {
        $groups = CommunityGroup::where('org_company_id', $this->findCompany($uid)->id)
            ->withCount($this->reviewCounts())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $groups->map($this->format(...))]);
    }

    public function show(string $uid, string $groupUid): JsonResponse
    {
        return response()->json(['data' => $this->format($this->findGroup($uid, $groupUid)->loadCount($this->reviewCounts()))]);
    }

    /** Quien crea el grupo queda dentro como administrador, para poder publicar también desde la app. */
    public function store(Request $request, string $uid): JsonResponse
    {
        $company = $this->findCompany($uid);
        $data = $request->validate($this->rules(creating: true));

        $group = DB::transaction(function () use ($company, $data, $request) {
            $group = CommunityGroup::create($data + [
                'org_company_id' => $company->id,
                'created_by' => $request->user()->id,
            ]);
            $this->memberships->add($group, $request->user(), MemberRole::Admin);

            return $group;
        });

        return response()->json(['data' => $this->format($group->refresh())], 201);
    }

    public function update(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $group->update($request->validate($this->rules()));

        return response()->json(['data' => $this->format($group->loadCount($this->reviewCounts()))]);
    }

    public function destroy(string $uid, string $groupUid): JsonResponse
    {
        $this->findGroup($uid, $groupUid)->delete();

        return response()->json(['success' => true]);
    }

    /** Enlace para subir una foto (portada o publicación) o un audio (publicación). */
    public function presign(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $file = $request->validate(CommunityMediaService::uploadRules());

        return response()->json(['data' => $this->media->presign($group, $request->user(), $file)], 201);
    }

    /** Cambia la portada por una foto ya subida, o la quita con media = null. */
    public function cover(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $data = $request->validate(['media' => ['present', 'nullable', 'string']]);

        $cover = $data['media'] ? $this->media->claim($group, $request->user(), [$data['media']], ['image'])->first() : null;
        $previous = $group->attachments()->get();

        DB::transaction(function () use ($group, $cover) {
            if ($cover) {
                $cover->fill(['status' => 'ready']);
                $group->attachments()->save($cover);
            }
            $group->update(['cover_path' => $cover?->path]);
        });

        $this->media->delete($previous);

        return response()->json(['data' => $this->format($group->loadCount($this->reviewCounts()))]);
    }

    private function rules(bool $creating = false): array
    {
        $presence = $creating ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'join_policy' => ['sometimes', Rule::enum(JoinPolicy::class)->except([JoinPolicy::Invite])],
            'post_policy' => ['sometimes', Rule::enum(AccessPolicy::class)],
            'comment_policy' => ['sometimes', Rule::enum(AccessPolicy::class)],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    private function reviewCounts(): array
    {
        return [
            'members as pending_count' => fn ($query) => $query->where('status', MemberStatus::Pending)->whereHas('user'),
            'reports as reports_count' => fn ($query) => $query->where('status', ReportStatus::Open)->whereHas('reportable'),
        ];
    }

    private function format(CommunityGroup $group): array
    {
        return $this->presenter->group($group) + [
            'post_policy' => $group->post_policy,
            'comment_policy' => $group->comment_policy,
            'is_active' => $group->is_active,
            'sort_order' => $group->sort_order ?? 0,
            'pending_count' => $group->pending_count ?? 0,
            'reports_count' => $group->reports_count ?? 0,
        ];
    }
}
