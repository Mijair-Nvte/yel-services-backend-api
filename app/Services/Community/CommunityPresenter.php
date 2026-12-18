<?php

namespace App\Services\Community;

use App\Enums\Community\MemberRole;
use App\Models\CommunityComment;
use App\Models\CommunityGroup;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Forma de los datos que reciben la app y el dashboard.
 * En la app nunca van el correo, el teléfono ni el id de otros usuarios.
 */
class CommunityPresenter
{
    public function __construct(private CommunityMediaService $media) {}

    public function group(CommunityGroup $group): array
    {
        return [
            'uid' => $group->uid,
            'name' => $group->name,
            'description' => $group->description,
            'cover_url' => $group->cover_path ? $this->media->url($group->cover_path) : null,
            'join_policy' => $group->join_policy,
            'members_count' => $group->members_count ?? 0,
            'posts_count' => $group->posts_count ?? 0,
            'last_post_at' => $group->last_post_at,
        ];
    }

    /** Grupo visto por un usuario de la app, con su membresía y lo que puede hacer. */
    public function groupFor(CommunityGroup $group, ?CommunityMember $member): array
    {
        $member?->setRelation('group', $group);
        $active = $member?->status->value === 'active';

        return $this->group($group) + [
            // none, pending, active, banned
            'membership' => in_array($member?->status->value, [null, 'left'], true) ? 'none' : $member->status->value,
            'role' => $active ? $member->role : null,
            'can_post' => $member?->canPost() ?? false,
            'can_comment' => $member?->canComment() ?? false,
            'has_unread' => $active && $group->last_post_at
                && (! $member->last_read_at || $group->last_post_at->gt($member->last_read_at)),
        ];
    }

    /**
     * @param  Collection<int, CommunityPost>  $posts  Con author.profile y attachments cargados
     */
    public function posts(Collection $posts, CommunityGroup $group, User $viewer, bool $canModerate): Collection
    {
        $roles = $this->roles($group, $posts->pluck('author_id'));
        $liked = $this->likedIds('community_post', $posts->pluck('id'), $viewer);
        $recent = $this->recentComments($posts, $group, $viewer, $canModerate);

        return $posts->map(fn (CommunityPost $post) => [
            'uid' => $post->uid,
            'type' => $post->type,
            'status' => $post->status,
            'body' => $post->body,
            'is_pinned' => $post->is_pinned,
            'published_at' => $post->published_at,
            'edited_at' => $post->edited_at,
            'author' => $this->author($post->author, $roles->get($post->author_id)),
            'media' => $post->attachments->map(fn ($media) => [
                'uid' => $media->uid, // Estable: sirve como llave de caché, porque el enlace cambia
                'kind' => $media->kind,
                'url' => $this->media->url($media->path),
                'mime_type' => $media->mime_type,
                'duration_seconds' => $media->duration_seconds, // Solo audio
            ])->values(),
            'comments_count' => $post->comments_count ?? 0,
            'likes_count' => $post->reactions_count ?? 0,
            'liked' => $liked->has($post->id),
            'is_mine' => $post->author_id === $viewer->id,
            'can_delete' => $canModerate || $post->author_id === $viewer->id,
            'recent_comments' => $recent->get($post->id, []),
        ])->values();
    }

    /** Por publicación y en orden de lectura. Vacío si no se cargó la relación (dashboard). */
    private function recentComments(Collection $posts, CommunityGroup $group, User $viewer, bool $canModerate): Collection
    {
        $comments = $posts->filter->relationLoaded('recentComments')->flatMap->recentComments->sortBy('id')->values();
        $presented = $this->comments($comments, $group, $viewer, $canModerate);

        return $comments->map(fn (CommunityComment $comment, int $i) => ['post' => $comment->community_post_id, 'data' => $presented[$i]])
            ->groupBy('post')
            ->map->pluck('data');
    }

    /** @param  Collection<int, CommunityComment>  $comments  Con author.profile cargado */
    public function comments(Collection $comments, CommunityGroup $group, User $viewer, bool $canModerate): Collection
    {
        $roles = $this->roles($group, $comments->pluck('author_id'));
        $liked = $this->likedIds('community_comment', $comments->pluck('id'), $viewer);

        return $comments->map(fn (CommunityComment $comment) => [
            'uid' => $comment->uid,
            'body' => $comment->body,
            'is_hidden' => $comment->is_hidden ?? false,
            'created_at' => $comment->created_at,
            'author' => $this->author($comment->author, $roles->get($comment->author_id)),
            'replies_count' => $comment->replies_count ?? 0,
            'likes_count' => $comment->reactions_count ?? 0,
            'liked' => $liked->has($comment->id),
            'is_mine' => $comment->author_id === $viewer->id,
            'can_delete' => $canModerate || $comment->author_id === $viewer->id,
        ])->values();
    }

    /** Solo para el dashboard: incluye datos de contacto. */
    public function member(CommunityMember $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->user->name,
            'email' => $member->user->email,
            'avatar_url' => $member->user->profile?->avatar_url,
            'role' => $member->role,
            'status' => $member->status,
            'can_post' => $member->can_post,
            'can_comment' => $member->can_comment,
            'muted_until' => $member->muted_until,
            'joined_at' => $member->joined_at,
            'requested_at' => $member->updated_at,
        ];
    }

    private function author(?User $user, ?MemberRole $role): array
    {
        return [
            'name' => $user?->name ?? 'Usuario eliminado',
            'avatar_url' => $user?->profile?->avatar_url,
            'role' => $role ?? MemberRole::Member,
        ];
    }

    private function roles(CommunityGroup $group, Collection $userIds): Collection
    {
        return $group->activeMembers()->whereIn('user_id', $userIds->filter()->unique())->get()->pluck('role', 'user_id');
    }

    private function likedIds(string $type, Collection $ids, User $viewer): Collection
    {
        return $viewer->newQuery()->getConnection()->table('community_reactions')
            ->where(['reactable_type' => $type, 'user_id' => $viewer->id, 'type' => 'like'])
            ->whereIn('reactable_id', $ids)
            ->pluck('reactable_id')
            ->flip();
    }
}
