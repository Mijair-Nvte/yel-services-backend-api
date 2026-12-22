<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columnas opcionales: las ventas anteriores y las de otros canales las dejan vacías.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_sales', function (Blueprint $table) {
            // Estado de EE. UU. donde se dará el servicio ("VA").
            $table->char('customer_state', 2)->nullable()->after('customer_origin');
            // Pago en Stripe: permite reconocer un reembolso y abrir el pago en su panel.
            $table->string('stripe_payment_intent_id')->nullable()->after('source_id')->index();
            // Momento en que se confirmó el pago, que puede ser días después de la compra.
            $table->timestamp('paid_at')->nullable()->after('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('org_sales', function (Blueprint $table) {
            $table->dropIndex(['stripe_payment_intent_id']);
            $table->dropColumn(['customer_state', 'stripe_payment_intent_id', 'paid_at']);
        });
    }
};
