<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Contenido reportado por los usuarios de la app, para que el equipo lo revise. */
    public function up(): void
    {
        Schema::create('community_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('org_company_id');
            $table->unsignedBigInteger('community_group_id');
            $table->string('reportable_type', 50); // community_post, community_comment
            $table->unsignedBigInteger('reportable_id');
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 20); // Valores en App\Enums\Community\ReportReason
            $table->string('status', 20)->default('open'); // open, resolved, dismissed
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            // Una persona reporta lo mismo una sola vez
            $table->unique(['reportable_type', 'reportable_id', 'reporter_id'], 'community_reports_unique');
            $table->index(['community_group_id', 'status', 'id'], 'community_reports_review_index');

            $table->foreign(['community_group_id', 'org_company_id'], 'community_reports_group_tenant_foreign')
                ->references(['id', 'org_company_id'])->on('community_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_reports');
    }
};
