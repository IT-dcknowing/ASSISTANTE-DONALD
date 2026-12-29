<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reprises_courriels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('boite_mail_id')->nullable()->constrained('boites_mail')->cascadeOnDelete();
            $table->string('dossier', 180)->unique()->comment('Même clé que courriels.dossier ou courriels_envoyes.dossier');
            $table->date('depuis')->comment('Jusqu’où remonter');
            $table->unsignedBigInteger('prochain_uid')->nullable()->comment('Les messages d’avant ce numéro restent à relire');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('restants')->default(0);
            $table->unsignedTinyInteger('essais')->default(0);
            $table->unsignedInteger('sautes')->default(0)->comment('Messages que le serveur n’a pas su donner');
            $table->timestamp('terminee_le')->nullable();
            $table->timestamps();
        });

        Schema::create('regles_courriels', function (Blueprint $table): void {
            $table->id();
            $table->string('cible', 255)->unique()->comment('Une adresse, ou @domaine');
            $table->string('categorie', 30);
            $table->timestamps();
        });

        Schema::table('courriels', function (Blueprint $table): void {
            $table->boolean('ancien')->default(false)->index()->comment('Repris en arrière : jamais annoncé comme une nouveauté');
        });

        // Rangés sans être expliqués parce qu'ils avaient plus d'une semaine : la reprise les fera lire.
        DB::table('courriels')->whereNull('analyse_le')->where('recu_le', '<', now()->subDays(7))->update(['ancien' => true]);

        // Les corrections déjà faites à la main deviennent des règles.
        foreach (DB::table('courriels')->where('categorie_corrigee', true)->whereNotNull('categorie')->orderBy('recu_le')->get(['expediteur_email', 'categorie']) as $corrige) {
            DB::table('regles_courriels')->updateOrInsert(
                ['cible' => mb_strtolower($corrige->expediteur_email)],
                ['categorie' => $corrige->categorie, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        Schema::table('courriels', function (Blueprint $table): void {
            $table->dropIndex(['ancien']);
        });
        Schema::table('courriels', function (Blueprint $table): void {
            $table->dropColumn('ancien');
        });
        Schema::dropIfExists('regles_courriels');
        Schema::dropIfExists('reprises_courriels');
    }
};
