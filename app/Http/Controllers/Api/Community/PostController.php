<?php

namespace App\Http\Controllers\Api\Community;

use App\Models\CommunityPost;
use App\Models\User;
use App\Rules\CommunityCleanText;
use App\Services\Community\CommunityContentService;
use App\Services\Community\CommunityMediaService;
use App\Services\Community\CommunityPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PostController extends CommunityController
{
    private const PER_PAGE = 15;

    public function __construct(
        private CommunityPresenter $presenter,
        private CommunityContentService $content,
        private CommunityMediaService $media,
    ) {}

    /** Muro del grupo. Las fijadas van aparte y solo en la primera página. */
    public function index(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($request, $groupUid);
        $canModerate = $this->canModerate($this->member($request, $group));
        $feed = $group->posts()->visible()->visibleTo($request->user(), $group->org_company_id)->with($this->relations($request->user(), $group->org_company_id))->latest('published_at')->latest('id');

        $page = (clone $feed)->where('is_pinned', false)->cursorPaginate(self::PER_PAGE);
        $pinned = $page->onFirstPage() ? (clone $feed)->where('is_pinned', true)->get() : collect();

        return response()->json([
            'pinned' => $this->presenter->posts($pinned, $group, $request->user(), $canModerate),
            'data' => $this->presenter->posts($page->getCollection(), $group, $request->user(), $canModerate),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    public function show(Request $request, string $companyUid, string $postUid): JsonResponse
    {
        [$post, $member] = $this->findPost($request, $postUid);

        return $this->respond($request, $post, $this->canModerate($member));
    }

    public function store(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($request, $groupUid);
        $member = $this->member($request, $group);
        abort_unless($member->canPost(), 403, 'No tienes permiso para publicar en este grupo.');

        $data = $request->validate([
            'body' => ['nullable', 'required_without:media', 'string', 'max:5000', new CommunityCleanText($group->org_company_id)],
        ] + CommunityMediaService::attachRules());

        $post = $this->content->createPost($group, $request->user(), $data['body'] ?? null, $data['media'] ?? []);

        return $this->respond($request, $post, $this->canModerate($member), 201);
    }

    /** Enlace para subir una foto o un audio directo al bucket privado. */
    public function presign(Request $request, string $companyUid, string $groupUid): JsonResponse
    {
        $group = $this->findGroup($request, $groupUid);
        abort_unless($this->member($request, $group)->canPost(), 403, 'No tienes permiso para publicar en este grupo.');

        $file = $request->validate(CommunityMediaService::uploadRules());

        return response()->json(['data' => $this->media->presign($group, $request->user(), $file)], 201);
    }

    public function destroy(Request $request, string $companyUid, string $postUid): JsonResponse
    {
        [$post, $member] = $this->findPost($request, $postUid);
        abort_unless($post->author_id === $request->user()->id || $this->canModerate($member), 403, 'No puedes eliminar esta publicación.');

        $this->content->deletePost($post);

        return response()->json(['success' => true]);
    }

    public function like(Request $request, string $companyUid, string $postUid): JsonResponse
    {
        return $this->setLike($request, $postUid, true);
    }

    public function unlike(Request $request, string $companyUid, string $postUid): JsonResponse
    {
        return $this->setLike($request, $postUid, false);
    }

    private function relations(User $viewer, int $companyId): array
    {
        return [
            'author.profile',
            'attachments',
            'recentComments' => fn ($comments) => $comments->visibleTo($viewer, $companyId)->with('author.profile'),
        ];
    }

    private function setLike(Request $request, string $postUid, bool $liked): JsonResponse
    {
        [$post] = $this->findPost($request, $postUid);
        $count = $this->content->setLike($post, $request->user(), $liked);

        return response()->json(['data' => ['liked' => $liked, 'likes_count' => $count]]);
    }

    private function respond(Request $request, CommunityPost $post, bool $canModerate, int $status = 200): JsonResponse
    {
        $post->load($this->relations($request->user(), $post->org_company_id));

        return response()->json([
            'data' => $this->presenter->posts(collect([$post]), $post->group, $request->user(), $canModerate)->first(),
        ], $status);
    }
}
