<?php

namespace App\Models;

use App\Enums\Community\PostStatus;
use App\Enums\Community\PostType;
use App\Models\Concerns\HidesBlockedAuthors;
use App\Models\Concerns\InheritsCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CommunityPost extends Model
{
    use HidesBlockedAuthors, InheritsCompany, SoftDeletes;

    protected $fillable = [
        'org_company_id',
        'community_group_id',
        'author_id',
        'type',
        'body',
        'meta',
        'status',
        'is_pinned',
        'published_at',
        'edited_at',
    ];

    protected $attributes = [
        'type' => 'text',
        'status' => 'published',
        'is_pinned' => false,
    ];

    protected $casts = [
        'type' => PostType::class,
        'status' => PostStatus::class,
        'meta' => 'array',
        'is_pinned' => 'boolean',
        'published_at' => 'datetime',
        'edited_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $post) {
            $post->uid ??= 'cps_'.Str::ulid();
        });

        static::saving(function (self $post) {
            if ($post->status === PostStatus::Published) {
                $post->published_at ??= now();
            }
        });
    }

    protected function companyRelation(): string
    {
        return 'group';
    }

    /** Visibles para los miembros (una fecha futura deja la publicación programada). */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Published)->where('published_at', '<=', now());
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CommunityGroup::class, 'community_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(CommunityComment::class);
    }

    /** Últimos comentarios principales, para mostrarlos en el muro. */
    public function recentComments(): HasMany
    {
        return $this->comments()->whereNull('parent_id')->where('is_hidden', false)->latest('id')->limit(5);
    }

    public function reactions(): MorphMany
    {
        return $this->morphMany(CommunityReaction::class, 'reactable');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(MediaAttachment::class, 'attachable')->orderBy('sort_order');
    }
}
