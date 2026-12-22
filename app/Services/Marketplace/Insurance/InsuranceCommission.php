<?php

namespace App\Services\Marketplace\Insurance;

use App\Models\OrgInsuranceApplication;

/**
 * Regla de la comisión de seguros de la tienda.
 *
 * - Se gana cuando la solicitud de un referido pasa a Won: queda pendiente de pago.
 * - Si después deja de estar en Won y aún no se pagó, se retira.
 * - Las solicitudes propias y las de YEL Pro o Investor no se calculan aquí.
 *
 * La llama el modelo cada vez que cambia el estatus, venga del dashboard o de GoHighLevel.
 */
class InsuranceCommission
{
    /** Solo prepara los valores; el modelo los guarda junto con el nuevo estatus. */
    public static function apply(OrgInsuranceApplication $application): void
    {
        if (! $application->isFromMarketplace() || $application->purpose !== OrgInsuranceApplication::PURPOSE_REFERRAL) {
            return;
        }

        if ($application->status === 'Won' && ! $application->hasCommission()) {
            $application->commission_status = 'pending';

            // Si el equipo escribió otro monto, se respeta.
            if ((float) $application->commission_amount === 0.0) {
                $application->commission_amount = config('marketplace.insurance.commission');
            }
        }

        if ($application->status !== 'Won' && $application->commission_status === 'pending') {
            $application->commission_status = 'not_applicable';
            $application->commission_amount = 0;
        }
    }
}
