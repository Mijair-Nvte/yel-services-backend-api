<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reacciones a publicaciones y comentarios.
     */
    public function up(): void
    {
        Schema::create('community_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            $table->string('reactable_type', 50); // community_post, community_comment
            $table->unsignedBigInteger('reactable_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20)->default('like');
            $table->timestamps();

            // Una reacción de cada tipo por persona
            $table->unique(['reactable_type', 'reactable_id', 'user_id', 'type'], 'community_reactions_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_reactions');
    }
};
