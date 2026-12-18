<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Miembros de cada grupo, con su rol y permisos.
     */
    public function up(): void
    {
        Schema::create('community_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('org_company_id');
            $table->unsignedBigInteger('community_group_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->string('role', 20)->default('member'); // admin, moderator, member
            $table->string('status', 20)->default('active'); // pending, active, left, banned

            // Permiso individual: null = aplica la regla del grupo, true/false = excepción para esta persona
            $table->boolean('can_post')->nullable();
            $table->boolean('can_comment')->nullable();
            $table->timestamp('muted_until')->nullable();

            $table->timestamp('joined_at')->nullable();
            $table->timestamp('last_read_at')->nullable(); // Para saber qué publicaciones no ha visto
            $table->timestamps();

            $table->unique(['community_group_id', 'user_id'], 'community_members_group_user_unique');
            $table->index(['user_id', 'org_company_id', 'status'], 'community_members_my_groups_index');
            $table->index(['community_group_id', 'status', 'role'], 'community_members_group_status_index');

            // El miembro y su grupo deben ser de la misma empresa
            $table->foreign(['community_group_id', 'org_company_id'], 'community_members_group_tenant_foreign')
                ->references(['id', 'org_company_id'])->on('community_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_members');
    }
};
