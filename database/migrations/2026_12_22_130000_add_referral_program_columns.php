<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_company_partners', function (Blueprint $table) {
            // Dónde se unió. null: YEL Pro, Investor o el dashboard.
            $table->string('source', 30)->nullable();
            // Políticas de "Gana refiriendo" que aceptó. null: todavía no se une desde la tienda.
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_version', 20)->nullable();
        });

        Schema::table('org_sales', function (Blueprint $table) {
            // Porcentaje con el que se calculó la comisión. null: la venta no se calculó en la tienda.
            $table->decimal('commission_percentage', 5, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('org_company_partners', function (Blueprint $table) {
            $table->dropColumn(['source', 'terms_accepted_at', 'terms_version']);
        });
        Schema::table('org_sales', function (Blueprint $table) {
            $table->dropColumn('commission_percentage');
        });
    }
};
