<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('votes', function (Blueprint $table) {
            $table->foreignId('utilisateur_id')->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->tinyInteger('valeur'); // +1 ou −1
            $table->timestamp('cree_le')->useCurrent();
            $table->primary(['utilisateur_id', 'adresse_id']); // règle 10
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('votes');
    }
};
