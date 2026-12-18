<?php

namespace App\Http\Controllers\Api\Community;

use App\Enums\Community\MemberRole;
use App\Enums\Community\MemberStatus;
use App\Http\Controllers\Controller;
use App\Models\CommunityComment;
use App\Models\CommunityGroup;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\OrgCompany;
use Illuminate\Http\Request;

/**
 * Base de las rutas de Comunidad para la app. Toda búsqueda parte de la empresa ya validada
 * por EnsureCommunityAccess, y el contenido solo se abre a miembros activos del grupo.
 */
abstract class CommunityController extends Controller
{
    protected function company(Request $request): OrgCompany
    {
        return $request->attributes->get('company');
    }

    protected function findGroup(Request $request, string $groupUid): CommunityGroup
    {
        return CommunityGroup::where('org_company_id', $this->company($request)->id)
            ->where('is_active', true)
            ->where('uid', $groupUid)
            ->firstOrFail();
    }

    /** Miembro activo del grupo, o 403. */
    protected function member(Request $request, CommunityGroup $group): CommunityMember
    {
        $member = $group->activeMembers()->where('user_id', $request->user()->id)->first();

        abort_unless($member, 403, 'Únete al grupo para ver su contenido.');

        return $member->setRelation('group', $group);
    }

    /** @return array{CommunityPost, CommunityMember} */
    protected function findPost(Request $request, string $postUid): array
    {
        $post = CommunityPost::where('org_company_id', $this->company($request)->id)
            ->where('uid', $postUid)
            ->visible()
            ->whereHas('group', fn ($group) => $group->where('is_active', true))
            ->with('group')
            ->firstOrFail();

        return [$post, $this->member($request, $post->group)];
    }

    /** @return array{CommunityComment, CommunityMember} */
    protected function findComment(Request $request, string $commentUid): array
    {
        $comment = CommunityComment::where('org_company_id', $this->company($request)->id)
            ->where('uid', $commentUid)
            ->visible()
            ->with('post')
            ->firstOrFail();

        abort_unless($comment->post, 404);
        [$post, $member] = $this->findPost($request, $comment->post->uid);

        return [$comment->setRelation('post', $post), $member];
    }

    protected function canModerate(CommunityMember $member): bool
    {
        return $member->status === MemberStatus::Active && $member->role->level() >= MemberRole::Moderator->level();
    }
}
