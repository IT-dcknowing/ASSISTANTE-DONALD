<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bilans', function (Blueprint $table): void {
            $table->id();
            $table->string('mois', 7)->unique()->comment('AAAA-MM');
            $table->string('origine', 20)->comment('premier, fin_de_mois ou demande');
            $table->longText('contenu')->comment('Chiffré (APP_KEY)');
            $table->timestamp('fait_le')->nullable();
            $table->timestamp('vu_le')->nullable();
            $table->string('envoye_a', 255)->nullable();
            $table->timestamp('envoye_le')->nullable();
            $table->string('erreur_envoi', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bilans');
    }
};
