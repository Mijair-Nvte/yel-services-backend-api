<?php

namespace App\Enums\Community;

/**
 * Quién puede hacer algo en un grupo (publicar, comentar).
 * Cada nivel incluye a los de arriba: "moderators" también permite a los admins.
 */
enum AccessPolicy: string
{
    case Admins = 'admins';
    case Moderators = 'moderators';
    case Members = 'members';

    public function allows(MemberRole $role): bool
    {
        return $role->level() >= match ($this) {
            self::Admins => MemberRole::Admin->level(),
            self::Moderators => MemberRole::Moderator->level(),
            self::Members => MemberRole::Member->level(),
        };
    }
}
