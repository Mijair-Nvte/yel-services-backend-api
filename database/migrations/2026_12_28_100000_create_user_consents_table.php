<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial de consentimientos de cada usuario (términos, SMS, correo).
     * Cada respuesta es una fila nueva: no se sobrescribe, para poder probar
     * qué aceptó la persona, cuándo, con qué texto y desde dónde.
     */
    public function up(): void
    {
        Schema::create('user_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('org_company_id')->nullable()->constrained('org_companies')->nullOnDelete();

            // terms_privacy | marketing_sms | marketing_email (ver config/consents.php)
            $table->string('type', 40);
            $table->boolean('granted');
            // checkbox: la persona marcó la casilla | notice: aviso sin casilla
            $table->string('method', 20);

            // Número al que aplica el permiso de SMS, WhatsApp y llamadas
            $table->string('phone', 30)->nullable();

            // Copia exacta del texto mostrado y la versión de ese texto
            $table->string('version', 40);
            $table->text('text');
            $table->json('document_urls')->nullable();

            $table->string('source', 30);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();

            $table->timestamp('recorded_at');
            // Cuando la persona retira el permiso (ej. responde STOP)
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_consents');
    }
};
