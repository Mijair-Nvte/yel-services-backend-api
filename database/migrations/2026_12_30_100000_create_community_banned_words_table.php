<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Palabras que cada empresa no permite en su Comunidad, además de la lista base
     * de config/community_filter.php.
     */
    public function up(): void
    {
        Schema::create('community_banned_words', function (Blueprint $table) {
            $table->id();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            // Tal como la escribió el administrador
            $table->string('word', 100);
            // Sin acentos, mayúsculas ni letras repetidas: es lo que se compara
            $table->string('normalized', 100);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['org_company_id', 'normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_banned_words');
    }
};
