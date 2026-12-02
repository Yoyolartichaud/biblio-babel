<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marque_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->string('titre', 100)->nullable();
            $table->boolean('a_convertir')->default(false); // adresse importée pas encore retrouvée ici (M12)
            $table->timestamp('cree_le')->useCurrent();
            $table->unique(['utilisateur_id', 'adresse_id']); // règle 7
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marque_pages');
    }
};
