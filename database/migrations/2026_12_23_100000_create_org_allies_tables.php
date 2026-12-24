<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aliados: empresas externas cuyos servicios se muestran en la tienda.
 * YEL no cobra ni presta esos servicios; solo guarda la solicitud y la envía al aliado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('org_allies', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 40)->unique();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            // Nombre comercial de quien presta el servicio.
            $table->string('name');
            // Lo que busca el cliente ("Impuestos"): es el texto del menú de la tienda.
            $table->string('topic', 60);
            $table->string('slug', 80);
            $table->string('summary', 500)->nullable();
            // Otras palabras con las que aparece en el buscador.
            $table->string('keywords', 500)->nullable();
            $table->string('logo')->nullable();
            // Correos del aliado que reciben los datos de contacto.
            $table->json('notification_emails')->nullable();
            // Aviso de que los datos se comparten con el aliado.
            $table->text('disclosure');
            $table->text('terms');
            // Sube sola cuando cambia el aviso o los términos.
            $table->unsignedInteger('terms_version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['org_company_id', 'slug']);
        });

        Schema::create('org_ally_services', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 40)->unique();
            $table->foreignId('org_ally_id')->constrained('org_allies')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Personas del equipo que reciben el aviso interno.
        Schema::create('org_ally_user', function (Blueprint $table) {
            $table->foreignId('org_ally_id')->constrained('org_allies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['org_ally_id', 'user_id']);
        });

        Schema::create('org_ally_requests', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 40)->unique();
            $table->foreignId('org_company_id')->constrained('org_companies')->cascadeOnDelete();
            $table->foreignId('org_ally_id')->constrained('org_allies')->restrictOnDelete();
            // Copias: la solicitud no cambia aunque después se edite el aliado.
            $table->string('ally_name');
            $table->string('service_name', 120);
            $table->string('name');
            $table->string('email');
            $table->string('phone', 30);
            $table->string('state', 2);
            $table->string('status', 20)->default('new');
            $table->text('notes')->nullable();
            // Prueba de la aceptación: qué texto, qué versión y cuándo.
            $table->timestamp('terms_accepted_at');
            $table->unsignedInteger('terms_version');
            $table->text('accepted_disclosure');
            $table->text('accepted_terms');
            $table->timestamps();

            $table->index(['org_company_id', 'status', 'created_at']);
            $table->index(['org_ally_id', 'email', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('org_ally_requests');
        Schema::dropIfExists('org_ally_user');
        Schema::dropIfExists('org_ally_services');
        Schema::dropIfExists('org_allies');
    }
};
