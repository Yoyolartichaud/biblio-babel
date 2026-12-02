<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BIBLIOTHEQUE : la nôtre (est_locale) et les pairs. Identifiant stable, URL qui change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bibliotheques', function (Blueprint $table) {
            $table->id();
            $table->string('identifiant', 40)->unique();
            $table->string('nom');
            $table->text('description')->nullable();
            $table->string('url_actuelle')->nullable();
            $table->boolean('est_locale')->default(false);
            $table->string('etat', 12)->default('inconnu'); // en_ligne | hors_ligne | inconnu
            $table->unsignedInteger('echecs_consecutifs')->default(0);
            $table->timestamp('dernier_contact_le')->nullable();
            $table->timestamp('vue_annuaire_le')->nullable();
            $table->string('empreinte_cle', 64)->nullable();
            $table->timestamp('cle_changee_le')->nullable();
            $table->string('application_web')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bibliotheques');
    }
};
