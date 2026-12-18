<?php

namespace App\Http\Controllers\Api\Community\Admin;

use App\Enums\Community\ReportStatus;
use App\Models\CommunityComment;
use App\Models\CommunityReport;
use App\Services\Community\CommunitySafetyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reportes por revisar. Ocultar o borrar el contenido los cierra; aquí solo se descartan. */
class AdminReportController extends AdminCommunityController
{
    public function index(string $uid, string $groupUid): JsonResponse
    {
        $page = $this->findGroup($uid, $groupUid)->reports()
            ->where('status', ReportStatus::Open)
            ->whereHas('reportable')
            ->with(['reporter', 'reportable.author'])
            ->orderBy('id')
            ->paginate(30);

        return response()->json([
            'data' => $page->getCollection()->map(fn (CommunityReport $report) => [
                'id' => $report->id,
                'reason' => $report->reason,
                'created_at' => $report->created_at,
                'reporter_name' => $report->reporter?->name ?? 'Usuario eliminado',
                'content' => [
                    'type' => $report->reportable instanceof CommunityComment ? 'comment' : 'post',
                    'uid' => $report->reportable->uid,
                    'body' => $report->reportable->body,
                    'author_name' => $report->reportable->author?->name ?? 'Usuario eliminado',
                ],
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** El contenido está bien: cierra este reporte y los demás del mismo contenido. */
    public function dismiss(Request $request, CommunitySafetyService $safety, string $uid, string $groupUid, int $reportId): JsonResponse
    {
        $report = $this->findGroup($uid, $groupUid)->reports()->whereHas('reportable')->with('reportable')->findOrFail($reportId);
        $safety->close($report->reportable, ReportStatus::Dismissed, $request->user());

        return response()->json(['success' => true]);
    }
}
