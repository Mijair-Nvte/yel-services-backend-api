<?php

namespace App\Enums\Community;

enum PostStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Hidden = 'hidden';
}
