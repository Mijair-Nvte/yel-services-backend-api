<?php

namespace App\Services\Community;

use App\Models\CommunityGroup;
use App\Models\OrgCompanyUser;
use App\Models\User;
use App\Services\Notifications\NotificationService;

/** Avisos en el dashboard, solo para quienes administran Comunidad en la empresa. */
class CommunityNotifier
{
    public function __construct(private NotificationService $notifications) {}

    public function joinRequested(CommunityGroup $group, User $requester): void
    {
        $this->notifyManagers($group, $requester, 'community.join_request', [
            'title' => "{$requester->name} quiere unirse a {$group->name}",
            'user_name' => $requester->name,
        ]);
    }

    public function contentReported(CommunityGroup $group, User $reporter): void
    {
        $this->notifyManagers($group, $reporter, 'community.report', [
            'title' => "Reportaron contenido en {$group->name}",
        ]);
    }

    private function notifyManagers(CommunityGroup $group, User $actor, string $type, array $data): void
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($group->org_company_id);

        try {
            $activeStaff = OrgCompanyUser::where('org_company_id', $group->org_company_id)->where('is_active', true)->pluck('user_id');

            $managers = User::permission('manage_community')->whereIn('id', $activeStaff)->get()
                ->merge(User::whereKey($group->company->owner_id)->get())
                ->unique('id')
                ->reject(fn (User $user) => $user->id === $actor->id);
        } finally {
            setPermissionsTeamId($previousTeam);
        }

        $this->notifications->send($managers, $type, $data + [
            'group_uid' => $group->uid,
            'group_name' => $group->name,
        ], $group->org_company_id);
    }
}
