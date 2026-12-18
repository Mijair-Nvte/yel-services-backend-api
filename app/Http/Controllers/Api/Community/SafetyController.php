<?php

namespace App\Http\Controllers\Api\Community;

use App\Enums\Community\ReportReason;
use App\Models\CommunityBlock;
use App\Services\Community\CommunitySafetyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SafetyController extends CommunityController
{
    public function __construct(private CommunitySafetyService $safety) {}

    /** $type es "posts" o "comments" (lo limita la ruta). */
    public function report(Request $request, string $companyUid, string $type, string $contentUid): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::enum(ReportReason::class)]]);
        [$content, $member] = $this->findContent($request, $type, $contentUid);

        $this->safety->report($member->group, $content, $request->user(), ReportReason::from($data['reason']));

        return response()->json(['success' => true], 201);
    }

    /** Bloquea a quien escribió el contenido. Se hace así para no exponer ids de usuarios en la app. */
    public function block(Request $request, string $companyUid, string $type, string $contentUid): JsonResponse
    {
        [$content] = $this->findContent($request, $type, $contentUid);

        $this->safety->block($this->company($request), $request->user(), $content->author_id);

        return response()->json(['success' => true], 201);
    }

    public function blocks(Request $request): JsonResponse
    {
        $blocks = $this->myBlocks($request)->with('blockedUser.profile')->latest('id')->get();

        return response()->json(['data' => $blocks->map(fn (CommunityBlock $block) => [
            'id' => $block->id,
            'name' => $block->blockedUser->name,
            'avatar_url' => $block->blockedUser->profile?->avatar_url,
        ])]);
    }

    public function unblock(Request $request, string $companyUid, int $blockId): JsonResponse
    {
        $this->myBlocks($request)->findOrFail($blockId)->delete();

        return response()->json(['success' => true]);
    }

    private function findContent(Request $request, string $type, string $uid): array
    {
        return $type === 'posts' ? $this->findPost($request, $uid) : $this->findComment($request, $uid);
    }

    private function myBlocks(Request $request)
    {
        return CommunityBlock::where('org_company_id', $this->company($request)->id)->where('user_id', $request->user()->id);
    }
}
