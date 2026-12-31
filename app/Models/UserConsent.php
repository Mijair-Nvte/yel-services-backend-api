<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una respuesta de consentimiento (términos, SMS o correo).
 * Es un historial: para cambiar de opinión se agrega otra fila o se marca revoked_at.
 */
class UserConsent extends Model
{
    public const TYPE_TERMS = 'terms_privacy';

    public const TYPE_MARKETING_SMS = 'marketing_sms';

    public const TYPE_MARKETING_EMAIL = 'marketing_email';

    public const TYPE_AI_ASSISTANT = 'ai_assistant';

    public const METHOD_CHECKBOX = 'checkbox';

    /** Botón "Acepto" de un aviso (ej. el del asistente con IA) */
    public const METHOD_BUTTON = 'button';

    public const METHOD_NOTICE = 'notice';

    protected $fillable = [
        'user_id',
        'org_company_id',
        'type',
        'granted',
        'method',
        'phone',
        'version',
        'text',
        'document_urls',
        'source',
        'ip_address',
        'user_agent',
        'recorded_at',
        'revoked_at',
    ];

    protected $casts = [
        'granted' => 'boolean',
        'document_urls' => 'array',
        'recorded_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    /** Permisos vigentes: aceptados y no retirados */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('granted', true)->whereNull('revoked_at');
    }
}
