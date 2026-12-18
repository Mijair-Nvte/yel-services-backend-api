<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityBlock extends Model
{
    protected $fillable = ['org_company_id', 'user_id', 'blocked_user_id'];

    public function blockedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_user_id')->withTrashed();
    }
}
