<?php

namespace App\Http\Controllers\Api\Community;

use App\Rules\CommunityCleanText;
use App\Services\Community\CommunityContentService;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends CommunityController
{
    private const PER_PAGE = 20;

    public function __construct(
        private CommunityPresenter $presenter,
        private CommunityContentService $content,
    ) {}

    /** Comentarios de una publicación, o las respuestas de uno con ?parent={uid}. */
    public function index(Request $request, string $companyUid, string $postUid): JsonResponse
    {
        $request->validate(['parent' => ['nullable', 'string']]);
        [$post, $member] = $this->findPost($request, $postUid);

        $parentId = $request->filled('parent')
            ? $post->comments()->visible()->where('uid', $request->input('parent'))->firstOrFail()->id
            : null;

        $page = $post->comments()
            ->visible()
            ->visibleTo($request->user(), $post->org_company_id)
            ->where('parent_id', $parentId)
            ->with('author.profile')
            ->orderBy('id')
            ->cursorPaginate(self::PER_PAGE);

        return response()->json([
            'data' => $this->presenter->comments($page->getCollection(), $post->group, $request->user(), $this->canModerate($member)),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function store(Request $request, string $companyUid, string $postUid): JsonResponse
    {
        [$post, $member] = $this->findPost($request, $postUid);
        abort_unless($member->canComment(), 403, 'No tienes permiso para comentar en este grupo.');

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000', new CommunityCleanText($post->group->org_company_id)],
            'parent' => ['nullable', 'string'],
        ]);

        $parent = isset($data['parent'])
            ? $post->comments()->visible()->where('uid', $data['parent'])->firstOrFail()
            : null;

        $comment = $this->content->createComment($post, $request->user(), $data['body'], $parent);

        return response()->json([
            'data' => $this->presenter->comments(collect([$comment->load('author.profile')]), $post->group, $request->user(), $this->canModerate($member))->first(),
        ], 201);
    }

    public function destroy(Request $request, string $companyUid, string $commentUid): JsonResponse
    {
        [$comment, $member] = $this->findComment($request, $commentUid);
        abort_unless($comment->author_id === $request->user()->id || $this->canModerate($member), 403, 'No puedes eliminar este comentario.');

        $this->content->deleteComment($comment);

        return response()->json(['success' => true]);
    }

    public function like(Request $request, string $companyUid, string $commentUid): JsonResponse
    {
        return $this->setLike($request, $commentUid, true);
    }

    public function unlike(Request $request, string $companyUid, string $commentUid): JsonResponse
    {
        return $this->setLike($request, $commentUid, false);
    }

    private function setLike(Request $request, string $commentUid, bool $liked): JsonResponse
    {
        [$comment] = $this->findComment($request, $commentUid);
        $count = $this->content->setLike($comment, $request->user(), $liked);

        return response()->json(['data' => ['liked' => $liked, 'likes_count' => $count]]);
    }
}
