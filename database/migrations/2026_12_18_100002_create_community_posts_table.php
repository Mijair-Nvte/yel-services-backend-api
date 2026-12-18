<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Publicaciones de un grupo.
     */
    public function up(): void
    {
        Schema::create('community_posts', function (Blueprint $table) {
            $table->id();
            $table->string('uid')->unique();
            $table->unsignedBigInteger('org_company_id');
            $table->unsignedBigInteger('community_group_id');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('type', 20)->default('text'); // text, image, audio, video, file, live
            $table->text('body')->nullable();
            $table->json('meta')->nullable(); // Datos propios del tipo (ej. link y hora de un en vivo)

            $table->string('status', 20)->default('published'); // draft, published, hidden
            $table->boolean('is_pinned')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('edited_at')->nullable();

            $table->unsignedInteger('comments_count')->default(0);
            $table->unsignedInteger('reactions_count')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['community_group_id', 'status', 'published_at', 'id'], 'community_posts_feed_index');
            $table->unique(['id', 'org_company_id'], 'community_posts_tenant_unique');

            // La publicación y su grupo deben ser de la misma empresa
            $table->foreign(['community_group_id', 'org_company_id'], 'community_posts_group_tenant_foreign')
                ->references(['id', 'org_company_id'])->on('community_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_posts');
    }
};
