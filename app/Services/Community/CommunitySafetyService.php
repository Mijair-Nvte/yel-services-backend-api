<?php

namespace App\Services\Community;

use App\Enums\Community\ReportReason;
use App\Enums\Community\ReportStatus;
use App\Models\CommunityBlock;
use App\Models\CommunityComment;
use App\Models\CommunityGroup;
use App\Models\CommunityPost;
use App\Models\CommunityReport;
use App\Models\OrgCompany;
use App\Models\User;

/** Reportes y bloqueos entre usuarios (los piden App Store y Google Play). */
class CommunitySafetyService
{
    public function __construct(private CommunityNotifier $notifier) {}

    public function report(CommunityGroup $group, CommunityPost|CommunityComment $content, User $reporter, ReportReason $reason): void
    {
        abort_if($content->author_id === $reporter->id, 422, 'No puedes reportar tu propio contenido.');

        $report = CommunityReport::firstOrCreate([
            'reportable_type' => $content->getMorphClass(),
            'reportable_id' => $content->id,
            'reporter_id' => $reporter->id,
        ], [
            'org_company_id' => $group->org_company_id,
            'community_group_id' => $group->id,
            'reason' => $reason,
        ]);

        // Un solo aviso por contenido, aunque lo reporten varias personas
        if ($report->wasRecentlyCreated && $this->openReports($content)->count() === 1) {
            $this->notifier->contentReported($group, $reporter);
        }
    }

    /** Cierra todos los reportes abiertos de un mismo contenido. */
    public function close(CommunityPost|CommunityComment $content, ReportStatus $status, ?User $by): void
    {
        $this->openReports($content)->update([
            'status' => $status,
            'resolved_by' => $by?->id,
            'resolved_at' => now(),
        ]);
    }

    public function block(OrgCompany $company, User $user, ?int $authorId): void
    {
        abort_if(! $authorId || $authorId === $user->id, 422, 'No se puede bloquear a esta persona.');

        CommunityBlock::firstOrCreate([
            'org_company_id' => $company->id,
            'user_id' => $user->id,
            'blocked_user_id' => $authorId,
        ]);
    }

    private function openReports(CommunityPost|CommunityComment $content)
    {
        return CommunityReport::where('reportable_type', $content->getMorphClass())
            ->where('reportable_id', $content->id)
            ->where('status', ReportStatus::Open);
    }
}
