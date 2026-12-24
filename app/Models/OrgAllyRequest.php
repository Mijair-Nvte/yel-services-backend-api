<?php

namespace App\Models;

use App\Enums\AllyRequestStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Solicitud de un cliente para un aliado. Solo guarda datos de contacto. */
class OrgAllyRequest extends Model
{
    use LogsActivity;

    protected $fillable = [
        'org_company_id',
        'org_ally_id',
        'ally_name',
        'service_name',
        'name',
        'email',
        'phone',
        'state',
        'status',
        'notes',
        'terms_accepted_at',
        'terms_version',
        'accepted_disclosure',
        'accepted_terms',
    ];

    protected $attributes = ['status' => AllyRequestStatus::New->value];

    protected $casts = [
        'status' => AllyRequestStatus::class,
        'terms_accepted_at' => 'datetime',
        'terms_version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $request) {
            $request->uid ??= 'alr_'.Str::ulid();
        });
    }

    /** Solo el seguimiento: los datos del cliente no se copian al historial. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'notes'])->logOnlyDirty()->dontSubmitEmptyLogs()->useLogName('ally_request');
    }

    public function ally(): BelongsTo
    {
        return $this->belongsTo(OrgAlly::class, 'org_ally_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }
}
