<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Respuestas del asistente con IA que una persona reportó.
     * Solo se guarda la respuesta reportada y el motivo, no la conversación.
     */
    public function up(): void
    {
        Schema::create('ai_reply_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('org_company_id')->nullable()->constrained('org_companies')->nullOnDelete();

            // Texto de la respuesta del asistente que se reportó
            $table->text('reply');
            // wrong | offensive | unsafe | other (ver AiReplyReport)
            $table->string('reason', 30);
            $table->string('comment', 500)->nullable();

            $table->string('source', 30)->nullable();
            // Cuando alguien del equipo lo revisa
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['org_company_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reply_reports');
    }
};
