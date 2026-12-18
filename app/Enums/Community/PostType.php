<?php

namespace App\Enums\Community;

enum PostType: string
{
    case Text = 'text';
    case Image = 'image';
    case Audio = 'audio';
    case Video = 'video';
    case File = 'file';
    case Live = 'live';
}
