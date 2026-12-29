<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('titre', 150);
            $table->text('consigne');
            $table->string('format', 30)->nullable()->comment('Format de rendu souhaité (word, excel, pdf…)');
            $table->string('statut', 20)->default('en_attente')->index();
            $table->string('session_id')->nullable()->comment('Session Claude Managed Agents');
            $table->string('curseur', 40)->nullable()->comment('Date du dernier événement lu (reprise)');
            $table->json('ids_vus')->nullable()->comment('Événements déjà traités à la date du curseur');
            $table->json('journal')->nullable()->comment('Étapes affichées pendant le travail');
            $table->longText('reponse')->nullable();
            $table->text('erreur')->nullable();
            $table->unsignedSmallInteger('incidents')->default(0)->comment('Incidents de communication consécutifs');
            $table->unsignedInteger('cout_centimes')->nullable()->comment('Coût au prix public, en cents de dollar');
            $table->boolean('recherche_web')->default(false);
            $table->timestamp('debut_at')->nullable();
            $table->timestamp('fin_at')->nullable();
            $table->timestamp('activite_at')->nullable()->comment('Dernier passage du suivi');
            $table->timestamps();
        });

        Schema::create('fichiers_travail', function (Blueprint $table) {
            $table->id();
            $table->foreignId('travail_id')->constrained('travaux')->cascadeOnDelete();
            $table->string('sens', 10)->comment('entree (déposé) ou sortie (produit par Donalde)');
            $table->string('nom');
            $table->string('chemin')->comment('Disque privé local');
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('taille')->default(0);
            $table->string('fichier_distant')->nullable()->comment('Identifiant Files API');
            $table->timestamps();

            $table->unique(['travail_id', 'sens', 'fichier_distant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fichiers_travail');
        Schema::dropIfExists('travaux');
    }
};
