<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class OrgCompanyPartner extends Model
{
    use HasFactory, LogsActivity;

    /** Nivel y ganancias para el dashboard. No es una columna: lo llena ReferralEarnings::attachMonth. */
    public ?array $performance = null;

    protected $fillable = [
        'org_company_id',
        'user_id',
        'org_seller_type_id',
        'referral_code',
        'tax_form_type',
        'tax_form_data',
        'custom_commission_type',
        'custom_commission_value',
        'status',
        'org_partner_tier_id',
        'lifetime_sales_volume',
        'source',
        'terms_accepted_at',
        'terms_version',
        'seller_type_changed_at',
    ];

    protected $casts = [
        'tax_form_data' => 'array',
        'terms_accepted_at' => 'datetime',
        'seller_type_changed_at' => 'datetime',
        'custom_commission_value' => 'decimal:2',
        'lifetime_sales_volume' => 'decimal:2',
    ];

    /**
     * Relación con la compañía
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    /**
     * Relación con el usuario (el partner)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relación: Un Partner pertenece a un Nivel de Ventas (Tier)
     */
    public function tier()
    {
        return $this->belongsTo(OrgPartnerTier::class, 'org_partner_tier_id');
    }

    public function sellerType()
    {
        return $this->belongsTo(OrgSellerType::class, 'org_seller_type_id');
    }

    /** Sin tipo asignado se trata como externo. */
    public function typeSlug(): string
    {
        return $this->sellerType?->slug === OrgSellerType::INTERNAL ? OrgSellerType::INTERNAL : OrgSellerType::EXTERNAL;
    }

    /** Guarda quién cambió el tipo o el estado. Los datos fiscales nunca van al historial. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['org_seller_type_id', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('seller');
    }
}
