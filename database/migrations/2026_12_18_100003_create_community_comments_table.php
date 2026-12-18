<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comentarios y respuestas de una publicación.
     */
    public function up(): void
    {
        Schema::create('community_comments', function (Blueprint $table) {
            $table->id();
            $table->string('uid')->unique();
            $table->unsignedBigInteger('org_company_id');
            $table->unsignedBigInteger('community_post_id');
            $table->unsignedBigInteger('parent_id')->nullable(); // Respuesta a otro comentario
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();

            $table->text('body')->nullable(); // Puede ir vacío si solo lleva un archivo
            $table->boolean('is_hidden')->default(false);
            $table->timestamp('edited_at')->nullable();

            $table->unsignedInteger('replies_count')->default(0);
            $table->unsignedInteger('reactions_count')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['community_post_id', 'parent_id', 'id'], 'community_comments_thread_index');
            $table->unique(['id', 'community_post_id'], 'community_comments_post_unique');

            // El comentario y su publicación deben ser de la misma empresa
            $table->foreign(['community_post_id', 'org_company_id'], 'community_comments_post_tenant_foreign')
                ->references(['id', 'org_company_id'])->on('community_posts')->cascadeOnDelete();
            // Una respuesta siempre es de la misma publicación que su comentario
            $table->foreign(['parent_id', 'community_post_id'], 'community_comments_parent_foreign')
                ->references(['id', 'community_post_id'])->on('community_comments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_comments');
    }
};
