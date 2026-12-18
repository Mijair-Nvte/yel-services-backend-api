<?php

namespace App\Services\Community;

use App\Enums\Community\PostStatus;
use App\Enums\Community\PostType;
use App\Enums\Community\ReportStatus;
use App\Models\CommunityComment;
use App\Models\CommunityGroup;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Publicaciones, comentarios y reacciones. Mantiene los contadores guardados.
 * Quién puede hacer cada cosa se decide antes, en los controladores.
 */
class CommunityContentService
{
    public function __construct(
        private CommunityMediaService $media,
        private CommunitySafetyService $safety,
    ) {}

    /** @param  string[]  $mediaUids */
    public function createPost(CommunityGroup $group, User $author, ?string $body, array $mediaUids = []): CommunityPost
    {
        $files = $this->media->claim($group, $author, $mediaUids);

        return DB::transaction(function () use ($group, $author, $body, $files) {
            $group = CommunityGroup::lockForUpdate()->findOrFail($group->id);

            $post = $group->posts()->create([
                'author_id' => $author->id,
                'type' => match (true) {
                    $files->contains('kind', 'audio') => PostType::Audio,
                    $files->isNotEmpty() => PostType::Image,
                    default => PostType::Text,
                },
                'body' => $body,
            ]);

            foreach ($files as $position => $file) {
                // Solo si nadie lo usó mientras tanto (por ejemplo, al tocar "Publicar" dos veces)
                $file->newQuery()->lockForUpdate()->whereKey($file->id)->whereNull('attachable_id')->firstOrFail();
                $file->fill(['status' => 'ready', 'sort_order' => $position]);
                $post->attachments()->save($file);
            }

            $this->refreshGroup($group);

            return $post;
        });
    }

    public function updatePost(CommunityPost $post, array $data): CommunityPost
    {
        return DB::transaction(function () use ($post, $data) {
            $group = CommunityGroup::lockForUpdate()->findOrFail($post->community_group_id);

            $post->fill($data);
            if ($post->isDirty('body')) {
                $post->edited_at = now();
            }
            $post->save();

            if ($post->status === PostStatus::Hidden) {
                $this->closeReports($post);
            }
            $this->refreshGroup($group);

            return $post;
        });
    }

    public function deletePost(CommunityPost $post): void
    {
        $attachments = $post->attachments;

        DB::transaction(function () use ($post) {
            $group = CommunityGroup::lockForUpdate()->findOrFail($post->community_group_id);
            $post->comments()->delete();
            $post->delete();
            $this->closeReports($post);
            $this->refreshGroup($group);
        });

        $this->media->delete($attachments);
    }

    public function createComment(CommunityPost $post, User $author, string $body, ?CommunityComment $parent = null): CommunityComment
    {
        return DB::transaction(function () use ($post, $author, $body, $parent) {
            $post = CommunityPost::lockForUpdate()->findOrFail($post->id);

            $comment = $post->comments()->create([
                'author_id' => $author->id,
                'body' => $body,
                // Un solo nivel: responder a una respuesta cae en el mismo hilo
                'parent_id' => $parent?->parent_id ?? $parent?->id,
            ]);

            $this->refreshComments($post, $comment);

            return $comment;
        });
    }

    public function setCommentHidden(CommunityComment $comment, bool $hidden): CommunityComment
    {
        return DB::transaction(function () use ($comment, $hidden) {
            $post = CommunityPost::lockForUpdate()->findOrFail($comment->community_post_id);
            $comment->update(['is_hidden' => $hidden]);
            if ($hidden) {
                $this->closeReports($comment);
            }
            $this->refreshComments($post, $comment);

            return $comment;
        });
    }

    /** Borrar un comentario borra también sus respuestas. */
    public function deleteComment(CommunityComment $comment): void
    {
        DB::transaction(function () use ($comment) {
            $post = CommunityPost::lockForUpdate()->findOrFail($comment->community_post_id);
            $comment->replies()->delete();
            $comment->delete();
            $this->closeReports($comment);
            $this->refreshComments($post, $comment);
        });
    }

    /** Deja el "me gusta" como se pide. Repetir la misma petición no cambia nada. */
    public function setLike(CommunityPost|CommunityComment $target, User $user, bool $liked): int
    {
        return DB::transaction(function () use ($target, $user, $liked) {
            $target = $target->newQuery()->lockForUpdate()->findOrFail($target->id);
            $like = $target->reactions()->where(['user_id' => $user->id, 'type' => 'like']);

            if (! $liked) {
                $like->delete();
            } elseif (! $like->exists()) {
                $target->reactions()->create(['user_id' => $user->id, 'type' => 'like', 'org_company_id' => $target->org_company_id]);
            }

            $target->timestamps = false;
            $target->forceFill(['reactions_count' => $target->reactions()->count()])->save();

            return $target->reactions_count;
        });
    }

    private function closeReports(CommunityPost|CommunityComment $content): void
    {
        $this->safety->close($content, ReportStatus::Resolved, auth()->user());
    }

    private function refreshGroup(CommunityGroup $group): void
    {
        $visible = $group->posts()->visible();

        $group->forceFill([
            'posts_count' => $visible->count(),
            'last_post_at' => $visible->max('published_at'),
        ])->save();
    }

    private function refreshComments(CommunityPost $post, CommunityComment $comment): void
    {
        $post->timestamps = false;
        $post->forceFill(['comments_count' => $post->comments()->visible()->count()])->save();

        if ($parent = $comment->parent) {
            $parent->timestamps = false;
            $parent->forceFill(['replies_count' => $parent->replies()->where('is_hidden', false)->count()])->save();
        }
    }
}
