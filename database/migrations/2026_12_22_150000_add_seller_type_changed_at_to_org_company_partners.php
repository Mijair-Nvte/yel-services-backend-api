<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_company_partners', function (Blueprint $table) {
            // Último cambio entre interno y externo. Las ventas anteriores conservan su comisión.
            $table->timestamp('seller_type_changed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('org_company_partners', function (Blueprint $table) {
            $table->dropColumn('seller_type_changed_at');
        });
    }
};
