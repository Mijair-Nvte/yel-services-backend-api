<?php

namespace App\Enums\Community;

enum JoinPolicy: string
{
    case Open = 'open';
    case Approval = 'approval';
    case Invite = 'invite';
}
