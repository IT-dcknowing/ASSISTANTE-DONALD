<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comptes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('libelle');
            $table->string('perimetre', 10)->comment('cabinet | perso');
            $table->string('type', 10)->comment('caisse | banque');
            $table->bigInteger('solde_ouverture')->default(0)->comment('FCFA');
            $table->date('date_ouverture')->nullable();
            $table->timestamps();
        });

        Schema::create('mouvements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compte_id')->constrained('comptes')->cascadeOnDelete();
            $table->date('date')->index();
            $table->string('sens', 15)->comment('encaissement | decaissement');
            $table->bigInteger('montant')->comment('FCFA, toujours positif');
            $table->string('poste')->nullable()->comment('Poste budgétaire');
            $table->string('tiers')->nullable();
            $table->string('piece')->nullable()->comment('Référence de la pièce justificative');
            $table->string('nature', 25)->default('operation')->comment('operation | financement_interne | financement_externe');
            $table->string('type_financement', 20)->nullable()->comment('apport | emprunt | tirage');
            $table->uuid('transfert')->nullable()->index()->comment('Relie les deux jambes d\'un transfert interne');
            $table->boolean('valide')->default(true)->comment('Faux : proposé par Donalde, en attente de validation');
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('paiements_recurrents', function (Blueprint $table) {
            $table->id();
            $table->string('libelle');
            $table->string('pole', 20)->default('famille');
            $table->bigInteger('montant');
            $table->string('frequence', 15)->default('mensuelle')->comment('mensuelle | trimestrielle | annuelle');
            $table->date('prochaine_echeance')->index();
            $table->unsignedTinyInteger('rappel_jours_avant')->default(3);
            $table->foreignId('compte_id')->nullable()->constrained('comptes')->nullOnDelete();
            $table->string('poste')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('lignes_budget', function (Blueprint $table) {
            $table->id();
            $table->string('perimetre', 10);
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois');
            $table->string('sens', 15);
            $table->string('poste');
            $table->bigInteger('montant_prevu');
            $table->timestamps();
            $table->unique(['perimetre', 'annee', 'mois', 'sens', 'poste']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_budget');
        Schema::dropIfExists('paiements_recurrents');
        Schema::dropIfExists('mouvements');
        Schema::dropIfExists('comptes');
    }
};
