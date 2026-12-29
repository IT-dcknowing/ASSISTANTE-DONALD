<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossiers_documents', function (Blueprint $table) {
            $table->id();
            $table->string('espace', 20)->index();
            $table->string('nom', 160);
            $table->string('cle', 190)->nullable()->unique()->comment('Repère du rangement automatique : tiers:12, domaine:exemple.ci, organisme:dgi');
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->nullOnDelete();
            $table->string('recherche', 255)->comment('Nom sans accent ni majuscule');
            $table->timestamps();
        });

        // La fiche d'un document : le fichier reste où il est arrivé, sans copie.
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('espace', 20);
            $table->foreignId('dossier_id')->nullable()->constrained('dossiers_documents')->nullOnDelete();
            $table->string('source', 15)->comment('courriel | discussion | travail | garde');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedSmallInteger('source_indice')->default(0);
            $table->string('origine', 10)->index()->comment('recu | donne | cree');
            $table->string('nom', 255);
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('taille')->default(0);
            $table->string('chemin', 500);
            $table->string('auteur', 255)->nullable();
            $table->string('auteur_email', 255)->nullable()->index();
            $table->string('objet', 500)->nullable();
            $table->boolean('suspect')->default(false);
            $table->boolean('range_a_la_main')->default(false);
            $table->dateTime('arrive_le')->index();
            $table->text('recherche')->comment('Nom, expéditeur et objet sans accent ni majuscule');
            $table->timestamps();

            $table->unique(['source', 'source_id', 'source_indice']);
            $table->index(['espace', 'dossier_id', 'arrive_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('dossiers_documents');
    }
};
