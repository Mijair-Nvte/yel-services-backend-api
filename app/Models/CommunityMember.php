<?php

namespace App\Models;

use App\Enums\Community\AccessPolicy;
use App\Enums\Community\MemberRole;
use App\Enums\Community\MemberStatus;
use App\Models\Concerns\InheritsCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityMember extends Model
{
    use InheritsCompany;

    protected $fillable = [
        'org_company_id',
        'community_group_id',
        'user_id',
        'role',
        'status',
        'can_post',
        'can_comment',
        'muted_until',
        'joined_at',
        'last_read_at',
    ];

    protected $attributes = [
        'role' => 'member',
        'status' => 'active',
    ];

    protected $casts = [
        'role' => MemberRole::class,
        'status' => MemberStatus::class,
        'can_post' => 'boolean',
        'can_comment' => 'boolean',
        'muted_until' => 'datetime',
        'joined_at' => 'datetime',
        'last_read_at' => 'datetime',
    ];

    protected function companyRelation(): string
    {
        return 'group';
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canPost(): bool
    {
        return $this->isAllowed($this->can_post, $this->group->post_policy);
    }

    public function canComment(): bool
    {
        return $this->isAllowed($this->can_comment, $this->group->comment_policy);
    }

    /** El permiso individual manda sobre la regla del grupo; estar silenciado manda sobre todo. */
    private function isAllowed(?bool $override, AccessPolicy $policy): bool
    {
        if ($this->status !== MemberStatus::Active || ! $this->group->is_active || $this->muted_until?->isFuture()) {
            return false;
        }

        return $override ?? $policy->allows($this->role);
    }
}
