<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A quién bloqueó cada usuario: deja de ver sus publicaciones y comentarios. */
    public function up(): void
    {
        Schema::create('community_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['org_company_id', 'user_id', 'blocked_user_id'], 'community_blocks_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_blocks');
    }
};
