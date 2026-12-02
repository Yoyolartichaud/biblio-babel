<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Règle 11 : exactement une cible (adresse ou collection) ; sans compte, il expire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('liens_courts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 8)->unique();
            $table->foreignId('utilisateur_id')->nullable()->constrained('utilisateurs')->cascadeOnDelete();
            $table->foreignId('collection_id')->nullable()->constrained('collections')->cascadeOnDelete();
            $table->foreignId('adresse_id')->nullable()->constrained('adresses');
            $table->string('passage', 3200)->nullable();
            $table->unsignedInteger('visites')->default(0);
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('masque_le')->nullable();
            $table->timestamp('cree_le')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('liens_courts');
    }
};
