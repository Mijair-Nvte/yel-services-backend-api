<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Opcional: los servicios existentes quedan sin categoría hasta que se clasifiquen.
     */
    public function up(): void
    {
        Schema::table('org_services', function (Blueprint $table) {
            $table->foreignId('org_service_category_id')
                ->nullable()
                ->after('org_company_id')
                ->constrained('org_service_categories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('org_services', function (Blueprint $table) {
            $table->dropConstrainedForeignId('org_service_category_id');
        });
    }
};
