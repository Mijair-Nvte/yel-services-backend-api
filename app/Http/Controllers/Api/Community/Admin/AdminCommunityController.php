<?php

namespace App\Http\Controllers\Api\Community\Admin;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\OrgCompany;

/**
 * Base de la administración de Comunidad en el dashboard.
 * Los permisos (view_community / manage_community) se exigen en las rutas.
 */
abstract class AdminCommunityController extends Controller
{
    protected function findCompany(string $uid): OrgCompany
    {
        return OrgCompany::where('uid', $uid)->firstOrFail();
    }

    protected function findGroup(string $uid, string $groupUid): CommunityGroup
    {
        return CommunityGroup::where('org_company_id', $this->findCompany($uid)->id)->where('uid', $groupUid)->firstOrFail();
    }

    protected function findMember(CommunityGroup $group, int $memberId): CommunityMember
    {
        return $group->members()->whereHas('user')->findOrFail($memberId);
    }

    protected function findPost(string $uid, string $postUid): CommunityPost
    {
        return CommunityPost::where('org_company_id', $this->findCompany($uid)->id)
            ->where('uid', $postUid)
            ->whereHas('group')
            ->with('group')
            ->firstOrFail();
    }
}
