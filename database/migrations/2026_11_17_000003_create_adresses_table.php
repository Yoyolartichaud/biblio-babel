<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADRESSE : une adresse n'est enregistrée qu'une fois (règle 2). page nulle = livre entier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bibliotheque_id')->constrained('bibliotheques');
            $table->text('hexagone'); // jusqu'à 3 004 caractères : pas d'index dessus
            $table->unsignedTinyInteger('mur');
            $table->unsignedTinyInteger('etagere');
            $table->unsignedTinyInteger('volume');
            $table->unsignedSmallInteger('page')->nullable();
            $table->string('empreinte', 64);      // SHA-256 de l'adresse
            $table->string('empreinte_livre', 64)->index();
            $table->foreignId('texte_banni_id')->nullable()->constrained('textes_bannis')->nullOnDelete();
            $table->timestamp('cree_le')->useCurrent();
            $table->unique(['bibliotheque_id', 'empreinte']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('adresses');
    }
};
