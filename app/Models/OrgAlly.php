<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Empresa externa que presta servicios mostrados en la tienda. */
class OrgAlly extends Model
{
    use LogsActivity;

    public const LOGO_DISK = 'r2_public';

    protected $fillable = [
        'org_company_id',
        'name',
        'topic',
        'slug',
        'summary',
        'keywords',
        'logo',
        'notification_emails',
        'disclosure',
        'terms',
        'is_active',
        'sort_order',
    ];

    protected $attributes = ['terms_version' => 1, 'is_active' => true, 'sort_order' => 0];

    protected $casts = [
        'notification_emails' => 'array',
        'terms_version' => 'integer',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $ally) {
            $ally->uid ??= 'aly_'.Str::ulid();
        });

        static::updating(function (self $ally) {
            if ($ally->isDirty(['disclosure', 'terms'])) {
                $ally->terms_version++;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('ally');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    public function services(): HasMany
    {
        return $this->hasMany(OrgAllyService::class)->orderBy('sort_order')->orderBy('id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(OrgAllyRequest::class);
    }

    /** Equipo interno que recibe el aviso de cada solicitud. */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'org_ally_user');
    }

    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->logo ? Storage::disk(self::LOGO_DISK)->url($this->logo) : null);
    }
}
