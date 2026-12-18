<?php

namespace App\Models;

use App\Enums\Community\ReportReason;
use App\Enums\Community\ReportStatus;
use App\Models\Concerns\InheritsCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CommunityReport extends Model
{
    use InheritsCompany;

    protected $fillable = [
        'org_company_id',
        'community_group_id',
        'reportable_type',
        'reportable_id',
        'reporter_id',
        'reason',
        'status',
        'resolved_by',
        'resolved_at',
    ];

    protected $attributes = ['status' => 'open'];

    protected $casts = [
        'reason' => ReportReason::class,
        'status' => ReportStatus::class,
        'resolved_at' => 'datetime',
    ];

    protected function companyRelation(): string
    {
        return 'group';
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id')->withTrashed();
    }
}
