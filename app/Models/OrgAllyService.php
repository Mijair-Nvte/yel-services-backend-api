<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OrgAllyService extends Model
{
    protected $fillable = ['org_ally_id', 'name', 'description', 'is_active', 'sort_order'];

    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::creating(function (self $service) {
            $service->uid ??= 'als_'.Str::ulid();
        });
    }

    public function ally(): BelongsTo
    {
        return $this->belongsTo(OrgAlly::class, 'org_ally_id');
    }
}
