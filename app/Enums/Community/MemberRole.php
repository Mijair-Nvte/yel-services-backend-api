<?php

namespace App\Enums\Community;

enum MemberRole: string
{
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Member = 'member';

    public function level(): int
    {
        return match ($this) {
            self::Admin => 3,
            self::Moderator => 2,
            self::Member => 1,
        };
    }
}
