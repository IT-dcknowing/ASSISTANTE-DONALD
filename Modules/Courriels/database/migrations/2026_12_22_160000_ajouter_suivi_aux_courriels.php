<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriels', function (Blueprint $table): void {
            $table->string('repondre_a', 255)->nullable()->comment('Reply-To, s’il diffère de l’expéditeur');
            $table->boolean('automatique')->default(false)->comment('Envoi en nombre ou automatique, d’après les en-têtes');
            $table->string('categorie', 30)->nullable()->index();
            $table->boolean('categorie_corrigee')->default(false)->comment('Catégorie choisie par le propriétaire');
            $table->string('urgence', 10)->nullable();
            $table->string('attendu', 20)->nullable()->comment('Ce que le message demande au propriétaire');
            $table->string('action', 300)->nullable();
            $table->date('echeance_le')->nullable();
            $table->string('signal', 20)->nullable()->comment('Signal d’alerte (cahier §14)');
            $table->string('signal_extrait', 300)->nullable();
            $table->boolean('suspect')->default(false);
            $table->string('suivi', 20)->default('aucun')->index();
            $table->timestamp('analyse_le')->nullable()->index();
            $table->unsignedTinyInteger('analyse_essais')->default(0);
            $table->timestamp('repondu_le')->nullable();
            $table->timestamp('traite_le')->nullable();
        });

        Schema::create('courriel_propositions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('courriel_id')->constrained('courriels')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('titre', 200);
            $table->string('pole', 20)->nullable();
            $table->dateTime('date_le')->nullable()->comment('Échéance de la tâche ou début du rendez-vous');
            $table->string('lieu', 200)->nullable();
            $table->text('texte')->nullable()->comment('Brouillon de réponse, chiffré (APP_KEY)');
            $table->string('statut', 20)->default('proposee')->index();
            $table->unsignedBigInteger('resultat_id')->nullable()->comment('Tâche, rendez-vous ou envoi créé');
            $table->timestamp('decide_le')->nullable();
            $table->timestamps();
        });

        Schema::create('courriels_envoyes', function (Blueprint $table): void {
            $table->id();
            $table->string('dossier', 180);
            $table->unsignedBigInteger('uid')->comment('UID IMAP dans le dossier des messages envoyés');
            $table->text('en_reponse_a')->nullable()->comment('Identifiants des messages auxquels il répond');
            $table->text('destinataires')->nullable();
            $table->string('sujet', 500)->nullable();
            $table->timestamp('envoye_le')->nullable()->index();
            $table->timestamps();

            $table->unique(['dossier', 'uid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriels_envoyes');
        Schema::dropIfExists('courriel_propositions');

        Schema::table('courriels', function (Blueprint $table): void {
            $table->dropIndex(['categorie']);
            $table->dropIndex(['suivi']);
            $table->dropIndex(['analyse_le']);
        });
        Schema::table('courriels', function (Blueprint $table): void {
            $table->dropColumn([
                'repondre_a', 'automatique', 'categorie', 'categorie_corrigee', 'urgence', 'attendu', 'action', 'echeance_le',
                'signal', 'signal_extrait', 'suspect', 'suivi', 'analyse_le', 'analyse_essais', 'repondu_le',
                'traite_le',
            ]);
        });
    }
};
