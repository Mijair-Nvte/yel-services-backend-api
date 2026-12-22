<?php

namespace App\Models;

use App\Services\Marketplace\Insurance\InsuranceCommission;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str; // Importación necesaria para generar cadenas aleatorias
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;
class OrgInsuranceApplication extends Model
{
    use HasFactory, SoftDeletes,LogsActivity;

    /** La solicitud es para quien la envía. */
    public const PURPOSE_SELF = 'self';

    /** La solicitud es para otra persona. */
    public const PURPOSE_REFERRAL = 'referral';

    public const PURPOSES = [self::PURPOSE_SELF, self::PURPOSE_REFERRAL];

    public const SOURCE_MARKETPLACE = 'marketplace';

    /**
     * Los atributos que se pueden asignar de forma masiva.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'uid',
        'org_company_id',
        'user_id',
        'purpose',
        'source',
        'org_customer_id',
        'assigned_to',
        'insurance_type',
        'status',
        'won_at',
        'commission_amount',  
        'commission_status',  
        'seller_payout_date', 
        'applicant_name',
        'applicant_email',
        'applicant_phone',
        'applicant_dob',
        'applicant_address',
        'applicant_state',
        'applicant_consent_at',
        'metadata',
        'notes',
    ];

    /**
     * Los atributos que deben ser casteados a tipos nativos.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'applicant_dob' => 'date',
        'applicant_consent_at' => 'datetime',
        'metadata' => 'array', 
        'commission_amount' => 'decimal:2',
        'seller_payout_date' => 'date',
          'won_at' => 'datetime',
    ];

    /**
     * Autogenerar el UID público cuando se crea la solicitud de seguro.
     */
    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->uid)) {
                $model->uid = 'ins_' . strtoupper(Str::random(16));
            }
        });

          // 2. Controlar automáticamente la fecha 'won_at' antes de actualizar
        static::updating(function ($model) {
            // Verificamos si el campo 'status' fue modificado en esta petición
            if ($model->isDirty('status')) {
                
                if ($model->status === 'Won') {
                    // Si cambió a Won, le ponemos la fecha y hora actual
                    $model->won_at = now();
                } else {
                    // Si cambió a cualquier otra cosa (Lost, Open, Abandon), reseteamos la fecha
                    $model->won_at = null;
                }

                InsuranceCommission::apply($model);
            }
        });
    }

    
    // ==========================================
    // 3. CONFIGURACIÓN DE ACTIVITY LOG
    // ==========================================
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable() // Registra cualquier cambio en los campos del array $fillable
            ->logOnlyDirty() // MUY IMPORTANTE: Solo guarda el log si el valor realmente cambió
            ->dontSubmitEmptyLogs() // Evita guardar logs basura si alguien le da a "Guardar" sin modificar nada
            ->useLogName('insurance_application'); // Etiqueta para filtrar fácilmente en la base de datos
    }
    public function isFromMarketplace(): bool
    {
        return $this->source === self::SOURCE_MARKETPLACE;
    }

    /** Ya tiene una comisión ganada, pagada o por pagar. */
    public function hasCommission(): bool
    {
        return in_array($this->commission_status, ['pending', 'paid'], true);
    }

    /**
     * Relación con la compañía (Tenant).
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(OrgCompany::class, 'org_company_id');
    }

    /**
     * Relación con el usuario (Cliente) que generó la solicitud.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Relación con el usuario interno o administrador asignado para el seguimiento.
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * Cliente centralizado de la solicitud de seguro
     */
    public function customer()
    {
        return $this->belongsTo(OrgCustomer::class, 'org_customer_id');
    }
}