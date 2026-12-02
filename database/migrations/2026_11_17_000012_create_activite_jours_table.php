<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Règle 21 : des compteurs par jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activite_jours', function (Blueprint $table) {
            $table->date('jour')->primary();
            $table->unsignedInteger('pages_lues')->default(0);
            $table->unsignedInteger('recherches')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activite_jours');
    }
};
