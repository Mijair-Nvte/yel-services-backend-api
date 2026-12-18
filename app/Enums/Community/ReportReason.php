<?php

namespace App\Enums\Community;

enum ReportReason: string
{
    case Spam = 'spam';
    case Abuse = 'abuse';
    case Sexual = 'sexual';
    case Misinformation = 'misinformation';
    case Other = 'other';
}
