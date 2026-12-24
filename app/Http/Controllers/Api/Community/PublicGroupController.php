<?php

namespace App\Http\Controllers\Api\Community;

use App\Enums\Community\JoinPolicy;
use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\OrgCompany;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;

/** Grupos que ve un visitante sin cuenta. Nunca incluye publicaciones, miembros ni grupos por invitación. */
class PublicGroupController extends Controller
{
    public function __invoke(string $companyUid, CommunityPresenter $presenter): JsonResponse
    {
        $company = OrgCompany::where('uid', $companyUid)->firstOrFail();

        $groups = CommunityGroup::where('org_company_id', $company->id)
            ->where('is_active', true)
            ->where('join_policy', '!=', JoinPolicy::Invite)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $groups->map(fn (CommunityGroup $group) => Arr::only($presenter->group($group), [
                'uid', 'name', 'description', 'cover_url', 'join_policy', 'members_count', 'posts_count',
            ])),
        ]);
    }
}
