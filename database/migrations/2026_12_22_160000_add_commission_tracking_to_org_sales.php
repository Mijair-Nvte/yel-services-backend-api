<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_sales', function (Blueprint $table) {
            // Día en que se pagó. `seller_payout_date` queda solo como la fecha programada.
            $table->date('commission_paid_at')->nullable();
            // El equipo escribió el monto o el porcentaje: el sistema ya no lo recalcula.
            $table->boolean('commission_is_manual')->default(false);

            $table->index(['org_company_id', 'created_at'], 'org_sales_company_date_index');
            $table->index(['org_company_id', 'commission_status', 'seller_payout_date'], 'org_sales_company_commission_index');
        });
    }

    public function down(): void
    {
        Schema::table('org_sales', function (Blueprint $table) {
            // MySQL necesita un índice para la llave foránea: se crea antes de quitar los otros.
            $table->index('org_company_id', 'org_sales_company_index');
            $table->dropIndex('org_sales_company_date_index');
            $table->dropIndex('org_sales_company_commission_index');
            $table->dropColumn(['commission_paid_at', 'commission_is_manual']);
        });
    }
};
