<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_insurance_applications', function (Blueprint $table) {
            // Cuándo confirmó quien refiere que tiene permiso para compartir los datos de la otra persona.
            $table->timestamp('applicant_consent_at')->nullable()->after('applicant_state');
        });
    }

    public function down(): void
    {
        Schema::table('org_insurance_applications', function (Blueprint $table) {
            $table->dropColumn('applicant_consent_at');
        });
    }
};
