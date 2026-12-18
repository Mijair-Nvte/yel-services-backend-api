<?php

namespace App\Models;

use App\Models\Concerns\HidesBlockedAuthors;
use App\Models\Concerns\InheritsCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CommunityComment extends Model
{
    use HidesBlockedAuthors, InheritsCompany, SoftDeletes;

    protected $fillable = [
        'org_company_id',
        'community_post_id',
        'parent_id',
        'author_id',
        'body',
        'is_hidden',
        'edited_at',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
        'edited_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $comment) {
            $comment->uid ??= 'ccm_'.Str::ulid();
        });
    }

    protected function companyRelation(): string
    {
        return 'post';
    }

    /** Ni el comentario ni el comentario al que responde están ocultos. */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_hidden', false)
            ->where(fn (Builder $q) => $q->whereNull('parent_id')
                ->orWhereHas('parent', fn (Builder $parent) => $parent->where('is_hidden', false)));
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(CommunityPost::class, 'community_post_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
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
