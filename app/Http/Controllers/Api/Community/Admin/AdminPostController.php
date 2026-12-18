<?php

namespace App\Http\Controllers\Api\Community\Admin;

use App\Enums\Community\PostStatus;
use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Services\Community\CommunityContentService;
use App\Services\Community\CommunityMediaService;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Publicar y moderar desde el dashboard. Aquí también se ve lo oculto. */
class AdminPostController extends AdminCommunityController
{
    public function __construct(
        private CommunityPresenter $presenter,
        private CommunityContentService $content,
    ) {}

    public function index(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $page = $group->posts()
            ->with(['author.profile', 'attachments'])
            ->latest('published_at')
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'data' => $this->presenter->posts($page->getCollection(), $group, $request->user(), true),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function store(Request $request, string $uid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($uid, $groupUid);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:media', 'string', 'max:5000'],
        ] + CommunityMediaService::attachRules());

        return $this->respond($request, $this->content->createPost($group, $request->user(), $data['body'] ?? null, $data['media'] ?? []), 201);
    }

    /** Editar texto, fijar, u ocultar y volver a mostrar. */
    public function update(Request $request, string $uid, string $postUid): JsonResponse
    {
        $post = $this->findPost($uid, $postUid);
        $data = $request->validate([
            // Una publicación sin archivos no puede quedarse sin texto
            'body' => ['sometimes', $post->attachments()->exists() ? 'nullable' : 'required', 'string', 'max:5000'],
            'is_pinned' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::enum(PostStatus::class)->except([PostStatus::Draft])],
        ]);

        return $this->respond($request, $this->content->updatePost($post, $data));
    }

    public function destroy(string $uid, string $postUid): JsonResponse
    {
        $this->content->deletePost($this->findPost($uid, $postUid));

        return response()->json(['success' => true]);
    }

    public function comments(Request $request, string $uid, string $postUid): JsonResponse
    {
        $request->validate(['parent' => ['nullable', 'string']]);
        $post = $this->findPost($uid, $postUid);
        $parentId = $request->filled('parent')
            ? $post->comments()->where('uid', $request->input('parent'))->firstOrFail()->id
            : null;

        $page = $post->comments()->where('parent_id', $parentId)->with('author.profile')->orderBy('id')->paginate(30);

        return response()->json([
            'data' => $this->presenter->comments($page->getCollection(), $post->group, $request->user(), true),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Comentar o responder como equipo, sin necesidad de ser miembro del grupo. */
    public function storeComment(Request $request, string $uid, string $postUid): JsonResponse
    {
        $post = $this->findPost($uid, $postUid);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent' => ['nullable', 'string'],
        ]);

        $parent = isset($data['parent']) ? $post->comments()->where('uid', $data['parent'])->firstOrFail() : null;
        $comment = $this->content->createComment($post, $request->user(), $data['body'], $parent);

        return response()->json([
            'data' => $this->presenter->comments(collect([$comment->load('author.profile')]), $post->group, $request->user(), true)->first(),
        ], 201);
    }

    public function updateComment(Request $request, string $uid, string $commentUid): JsonResponse
    {
        $data = $request->validate(['is_hidden' => ['required', 'boolean']]);
        $comment = $this->content->setCommentHidden($this->findComment($uid, $commentUid), (bool) $data['is_hidden']);

        return response()->json([
            'data' => $this->presenter->comments(collect([$comment->load('author.profile')]), $comment->post->group, $request->user(), true)->first(),
        ]);
    }

    public function destroyComment(string $uid, string $commentUid): JsonResponse
    {
        $this->content->deleteComment($this->findComment($uid, $commentUid));

        return response()->json(['success' => true]);
    }

    private function findComment(string $uid, string $commentUid): CommunityComment
    {
        return CommunityComment::where('org_company_id', $this->findCompany($uid)->id)
            ->where('uid', $commentUid)
            ->whereHas('post.group')
            ->with('post.group')
            ->firstOrFail();
    }

    private function respond(Request $request, CommunityPost $post, int $status = 200): JsonResponse
    {
        $post->load(['author.profile', 'attachments', 'group']);

        return response()->json([
            'data' => $this->presenter->posts(collect([$post]), $post->group, $request->user(), true)->first(),
        ], $status);
    }
}
