<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tipo de curso: 'course' (curso normal) o 'class' (clases grabadas de sesiones en vivo).
     * Todos los cursos existentes quedan como 'course'.
     */
    public function up(): void
    {
        Schema::table('org_courses', function (Blueprint $table) {
            $table->string('type', 20)->default('course')->after('slug');
            $table->index(['org_company_id', 'type'], 'org_courses_company_type_index');
        });
    }

    public function down(): void
    {
        Schema::table('org_courses', function (Blueprint $table) {
            $table->dropIndex('org_courses_company_type_index');
            $table->dropColumn('type');
        });
    }
};
