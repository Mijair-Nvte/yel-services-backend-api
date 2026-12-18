<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Grupos de la comunidad. Cada grupo pertenece a una sola empresa.
     */
    public function up(): void
    {
        Schema::create('community_groups', function (Blueprint $table) {
            $table->id();
            $table->string('uid')->unique();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('name');
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();

            // Reglas del grupo (valores en App\Enums\Community)
            $table->string('join_policy', 20)->default('open'); // open, approval, invite
            $table->string('post_policy', 20)->default('admins'); // admins, moderators, members
            $table->string('comment_policy', 20)->default('members'); // admins, moderators, members

            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);

            // Contadores guardados para no contar en cada carga
            $table->unsignedInteger('members_count')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->timestamp('last_post_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['org_company_id', 'is_active', 'sort_order'], 'community_groups_listing_index');
            // Necesario para las llaves compuestas que impiden mezclar empresas
            $table->unique(['id', 'org_company_id'], 'community_groups_tenant_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_groups');
    }
};
