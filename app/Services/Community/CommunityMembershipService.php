<?php

namespace App\Services\Community;

use App\Enums\Community\JoinPolicy;
use App\Enums\Community\MemberRole;
use App\Enums\Community\MemberStatus;
use App\Models\CommunityGroup;
use App\Models\CommunityMember;
use App\Models\OrgCompany;
use App\Models\OrgCompanyUser;
use App\Models\OrgCourseEnrollment;
use App\Models\OrgCustomer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Quién entra y sale de los grupos. Las filas de community_members nunca se borran:
 * salir deja el estado "left", para que salir y volver a entrar no quite un silencio o un bloqueo.
 */
class CommunityMembershipService
{
    public function __construct(private CommunityNotifier $notifier) {}

    /** Clientes registrados en la app, alumnos inscritos, equipo activo o dueño de la empresa. */
    public function belongsToCompany(User $user, OrgCompany $company): bool
    {
        return $company->owner_id === $user->id
            || OrgCustomer::where('org_company_id', $company->id)->where('user_id', $user->id)->exists()
            || OrgCourseEnrollment::where('org_company_id', $company->id)->where('user_id', $user->id)->exists()
            || OrgCompanyUser::where('org_company_id', $company->id)->where('user_id', $user->id)->where('is_active', true)->exists();
    }

    /** Entra al instante si el grupo es abierto; si pide aprobación, deja la solicitud pendiente. */
    public function join(CommunityGroup $group, User $user): CommunityMember
    {
        [$member, $isNewRequest] = DB::transaction(function () use ($group, $user) {
            $group = $this->lock($group);
            $member = $group->members()->firstOrNew(['user_id' => $user->id], ['status' => MemberStatus::Left]);

            abort_if($member->status === MemberStatus::Banned, 403, 'No puedes unirte a este grupo.');

            if ($member->status === MemberStatus::Active) {
                return [$member, false];
            }

            abort_if($group->join_policy === JoinPolicy::Invite, 403, 'Este grupo es solo por invitación.');

            if ($group->join_policy === JoinPolicy::Open) {
                $this->activate($group, $member);

                return [$member, false];
            }

            $isNew = $member->status !== MemberStatus::Pending;
            $member->fill(['status' => MemberStatus::Pending, 'role' => MemberRole::Member])->save();

            return [$member, $isNew];
        });

        if ($isNewRequest) {
            $this->notifier->joinRequested($group, $user);
        }

        return $member;
    }

    /** Salir del grupo o cancelar la solicitud. */
    public function leave(CommunityGroup $group, User $user): void
    {
        DB::transaction(function () use ($group, $user) {
            $group = $this->lock($group);
            $member = $group->members()->where('user_id', $user->id)->first();

            if ($member && in_array($member->status, [MemberStatus::Active, MemberStatus::Pending], true)) {
                $this->deactivate($group, $member, MemberStatus::Left);
            }
        });
    }

    /** Al eliminar la cuenta, sale de todos sus grupos. */
    public function leaveAll(User $user): void
    {
        CommunityMember::where('user_id', $user->id)
            ->whereIn('status', [MemberStatus::Active, MemberStatus::Pending])
            ->whereHas('group')
            ->with('group')
            ->orderBy('community_group_id')
            ->get()
            ->each(fn (CommunityMember $member) => $this->leave($member->group, $user));
    }

    /** El equipo agrega a alguien directamente, con el rol indicado. */
    public function add(CommunityGroup $group, User $user, MemberRole $role): CommunityMember
    {
        return DB::transaction(function () use ($group, $user, $role) {
            $group = $this->lock($group);
            $member = $group->members()->firstOrNew(['user_id' => $user->id], ['status' => MemberStatus::Left]);

            abort_if($member->status === MemberStatus::Active, 422, 'Esta persona ya es miembro del grupo.');

            return $this->activate($group, $member, $role);
        });
    }

    public function approve(CommunityGroup $group, CommunityMember $member): CommunityMember
    {
        return $this->transition($group, $member, [MemberStatus::Pending], MemberStatus::Active);
    }

    public function reject(CommunityGroup $group, CommunityMember $member): CommunityMember
    {
        return $this->transition($group, $member, [MemberStatus::Pending], MemberStatus::Left);
    }

    /** Sacar del grupo: puede volver a unirse. */
    public function remove(CommunityGroup $group, CommunityMember $member): CommunityMember
    {
        return $this->transition($group, $member, [MemberStatus::Active], MemberStatus::Left);
    }

    /** Bloquear: no puede volver a unirse. */
    public function ban(CommunityGroup $group, CommunityMember $member): CommunityMember
    {
        return $this->transition($group, $member, [MemberStatus::Active, MemberStatus::Pending, MemberStatus::Left], MemberStatus::Banned);
    }

    /** Quitar el bloqueo: no lo regresa al grupo, solo le permite volver a unirse. */
    public function unban(CommunityGroup $group, CommunityMember $member): CommunityMember
    {
        return $this->transition($group, $member, [MemberStatus::Banned], MemberStatus::Left);
    }

    /** @param  MemberStatus[]  $from */
    private function transition(CommunityGroup $group, CommunityMember $member, array $from, MemberStatus $to): CommunityMember
    {
        return DB::transaction(function () use ($group, $member, $from, $to) {
            $group = $this->lock($group);
            $member = $group->members()->findOrFail($member->id);

            // Otro administrador pudo atenderlo antes
            abort_unless(in_array($member->status, $from, true), 409, 'El estado de esta persona ya cambió. Actualiza la lista.');

            return $to === MemberStatus::Active
                ? $this->activate($group, $member)
                : $this->deactivate($group, $member, $to);
        });
    }

    private function activate(CommunityGroup $group, CommunityMember $member, MemberRole $role = MemberRole::Member): CommunityMember
    {
        $member->fill([
            'status' => MemberStatus::Active,
            'role' => $role,
            'joined_at' => now(),
            'last_read_at' => now(),
        ])->save();

        $this->refreshCount($group);

        return $member;
    }

    private function deactivate(CommunityGroup $group, CommunityMember $member, MemberStatus $status): CommunityMember
    {
        $member->fill(['status' => $status, 'role' => MemberRole::Member])->save();

        $this->refreshCount($group);

        return $member;
    }

    private function refreshCount(CommunityGroup $group): void
    {
        $group->forceFill(['members_count' => $group->activeMembers()->count()])->save();
    }

    private function lock(CommunityGroup $group): CommunityGroup
    {
        return CommunityGroup::lockForUpdate()->findOrFail($group->id);
    }
}
