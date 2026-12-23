<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class OrgSale extends Model
{
    use HasFactory, LogsActivity, SoftDeletes;

    /** El historial guarda cambios y borrados, no cada venta que entra. */
    protected static array $recordEvents = ['updated', 'deleted'];

    protected $fillable = [
        'uid',
        'org_company_id',
        'org_customer_id',
        'source_type',
        'source_id',
        'stripe_payment_intent_id',
        
        'customer_origin',
        'customer_state',
        'product_name',
        'org_service_id',
        'total_amount',
        'payment_status',
        'paid_at',
        'seller_id',
       'referral_code',
        'commission_percentage',
        'commission_amount',
        'commission_status',
        'commission_is_manual',
        'seller_payout_date',
        'commission_paid_at',
        'processor_id',
        'processor_commission_amount',
        'processor_commission_status',
        'processor_payout_date',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'seller_payout_date' => 'date',
        'commission_paid_at' => 'date',
        'commission_is_manual' => 'boolean',
        'processor_payout_date' => 'date',
        'total_amount' => 'decimal:2',
        'commission_percentage' => 'decimal:2',
        'commission_amount' => 'decimal:2',
        'processor_commission_amount' => 'decimal:2',
    ];

    // Autogenerar el UID cuando se crea la venta
    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = 'sls_'.strtoupper(Str::random(26));
            }
        });
    }

    public function company()
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    public function seller()
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function processor()
    {
        return $this->belongsTo(User::class, 'processor_id');
    }

    public function service()
    {
        return $this->belongsTo(OrgService::class, 'org_service_id');
    }


    public function customer()
    {
        return $this->belongsTo(OrgCustomer::class, 'org_customer_id');
    }
    
    /**
     * Orden de servicio generada por esta venta
     */
    public function serviceOrder()
    {
        return $this->hasOne(OrgServiceOrder::class, 'org_sale_id');
    }

    /** Día en que se cobró. YEL Pro no guarda `paid_at`: registra la venta al cobrarla. */
    public function soldAt(): CarbonInterface
    {
        return $this->paid_at ?? $this->created_at;
    }

    /** Quién cambió el monto, el vendedor o la comisión, y cuándo. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'product_name', 'total_amount', 'payment_status', 'seller_id', 'commission_percentage',
                'commission_amount', 'commission_status', 'seller_payout_date', 'commission_paid_at',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('sale');
    }
    
}
