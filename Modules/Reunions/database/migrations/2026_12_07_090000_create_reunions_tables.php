<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reunions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('titre');
            $table->string('pole', 20)->default('cabinet');
            $table->text('participants')->nullable();
            $table->string('statut', 20)->default('en_cours')->index();
            $table->string('mode_transcription', 20)->default('navigateur')->comment('navigateur ou serveur');
            $table->timestamp('debut_at');
            $table->timestamp('fin_at')->nullable();
            $table->json('rapport')->nullable()->comment('Compte rendu structuré rédigé par Donalde');
            $table->timestamp('rapport_at')->nullable();
            $table->timestamp('taches_creees_at')->nullable();
            $table->timestamps();
        });

        Schema::create('segments_reunion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reunion_id')->constrained('reunions')->cascadeOnDelete();
            $table->string('source', 20)->comment('navigateur ou serveur');
            $table->unsignedInteger('sequence')->comment('Numéro envoyé par le client : rend les envois idempotents');
            $table->unsignedInteger('debut_seconde')->default(0)->comment('Secondes depuis le début de la réunion');
            $table->unsignedInteger('duree_seconde')->nullable();
            $table->text('texte');
            $table->timestamps();

            $table->unique(['reunion_id', 'source', 'sequence']);
            $table->index(['reunion_id', 'debut_seconde']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('segments_reunion');
        Schema::dropIfExists('reunions');
    }
};
