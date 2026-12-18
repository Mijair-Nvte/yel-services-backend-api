<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fotos, audios, videos y archivos. Es genérica: hoy la usa Comunidad, después cualquier módulo.
     * El archivo vive en el bucket privado; aquí solo se guarda la ruta.
     */
    public function up(): void
    {
        Schema::create('media_attachments', function (Blueprint $table) {
            $table->id();
            $table->string('uid')->unique();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

            // Vacío mientras el archivo se sube y todavía no pertenece a nada
            $table->string('attachable_type', 50)->nullable();
            $table->unsignedBigInteger('attachable_id')->nullable();

            $table->string('kind', 20); // image, audio, video, file
            $table->string('status', 20)->default('pending'); // pending, ready
            $table->string('disk', 30)->default('r2');
            $table->string('path', 500);
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('file_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable(); // Audio y video
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['attachable_type', 'attachable_id', 'sort_order'], 'media_attachments_attachable_index');
            $table->index(['status', 'created_at'], 'media_attachments_cleanup_index'); // Limpiar subidas abandonadas
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_attachments');
    }
};
