<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rapports_equipe', function (Blueprint $table): void {
            $table->id();
            $table->date('semaine_du')->unique();
            // Chiffré par l'application (cast encrypted:array).
            $table->longText('donnees');
            $table->timestamp('releve_le');
            $table->timestamp('envoye_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rapports_equipe');
    }
};
