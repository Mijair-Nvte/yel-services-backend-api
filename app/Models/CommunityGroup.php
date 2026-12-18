<?php

namespace App\Models;

use App\Enums\Community\AccessPolicy;
use App\Enums\Community\JoinPolicy;
use App\Enums\Community\MemberStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CommunityGroup extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'org_company_id',
        'created_by',
        'name',
        'description',
        'cover_path',
        'join_policy',
        'post_policy',
        'comment_policy',
        'is_active',
        'sort_order',
    ];

    // Mismos valores por defecto que la base, para que un grupo recién creado ya los tenga
    protected $attributes = [
        'join_policy' => 'open',
        'post_policy' => 'admins',
        'comment_policy' => 'members',
        'is_active' => true,
    ];

    protected $casts = [
        'join_policy' => JoinPolicy::class,
        'post_policy' => AccessPolicy::class,
        'comment_policy' => AccessPolicy::class,
        'is_active' => 'boolean',
        'last_post_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $group) {
            $group->uid ??= 'cgr_'.Str::ulid();
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(CommunityMember::class);
    }

    public function activeMembers(): HasMany
    {
        return $this->members()->where('status', MemberStatus::Active);
    }

    /** Portada (la ruta actual vive en cover_path). */
    public function attachments(): MorphMany
    {
        return $this->morphMany(MediaAttachment::class, 'attachable');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(CommunityReport::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }
}
