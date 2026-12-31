<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Palabra que una empresa no permite en su Comunidad. */
class CommunityBannedWord extends Model
{
    protected $fillable = ['org_company_id', 'word', 'normalized', 'created_by'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
