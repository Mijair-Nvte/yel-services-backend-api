<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_insurance_applications', function (Blueprint $table) {
            // self: para quien la envía. referral: para otra persona, y puede ganar comisión.
            $table->string('purpose', 20)->default('referral')->after('user_id');
            // null: llegó desde YEL Pro o Investor.
            $table->string('source', 30)->nullable()->after('purpose');
        });
    }

    public function down(): void
    {
        Schema::table('org_insurance_applications', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'source']);
        });
    }
};
