<?php

namespace App\Enums\Community;

enum MemberStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Left = 'left';
    case Banned = 'banned';
}
