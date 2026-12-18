<?php

namespace App\Models;

use App\Models\Concerns\InheritsCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class MediaAttachment extends Model
{
    use InheritsCompany, SoftDeletes;

    protected $fillable = [
        'org_company_id',
        'uploaded_by',
        'attachable_type',
        'attachable_id',
        'kind',
        'status',
        'disk',
        'path',
        'thumbnail_path',
        'file_name',
        'mime_type',
        'file_size',
        'duration_seconds',
        'width',
        'height',
        'sort_order',
    ];

    // La ruta del bucket privado nunca sale en la API; se entrega un enlace temporal
    protected $hidden = ['disk', 'path', 'thumbnail_path'];

    protected static function booted(): void
    {
        static::creating(function (self $attachment) {
            $attachment->uid ??= 'med_'.Str::ulid();
        });
    }

    protected function companyRelation(): string
    {
        return 'attachable';
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
