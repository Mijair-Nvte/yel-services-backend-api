<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una respuesta del asistente con IA que la persona reportó.
 */
class AiReplyReport extends Model
{
    /** Motivos permitidos (el texto que se muestra vive en la app) */
    public const REASONS = ['wrong', 'offensive', 'unsafe', 'other'];

    protected $fillable = [
        'user_id',
        'org_company_id',
        'reply',
        'reason',
        'comment',
        'source',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }
}
