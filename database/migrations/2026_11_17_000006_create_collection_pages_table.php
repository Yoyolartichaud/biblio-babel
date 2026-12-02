<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Règle 8 : clé (collection_id, position), une même page peut revenir deux fois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('collection_pages', function (Blueprint $table) {
            $table->foreignId('collection_id')->constrained('collections')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignId('adresse_id')->constrained('adresses');
            $table->boolean('a_convertir')->default(false);
            $table->primary(['collection_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_pages');
    }
};
