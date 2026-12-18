<?php

namespace App\Models;

use App\Models\Concerns\InheritsCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CommunityReaction extends Model
{
    use InheritsCompany;

    protected $fillable = [
        'org_company_id',
        'reactable_type',
        'reactable_id',
        'user_id',
        'type',
    ];

    protected function companyRelation(): string
    {
        return 'reactable';
    }

    public function reactable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
