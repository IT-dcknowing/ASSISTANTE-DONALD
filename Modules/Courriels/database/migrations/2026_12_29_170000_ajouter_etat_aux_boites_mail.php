<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boites_mail', function (Blueprint $table): void {
            $table->unsignedBigInteger('dernier_uid')->nullable()->comment('Dernier message examiné, rangé ou non');
            $table->timestamp('connectee_le')->nullable()->comment('Dernière connexion réussie faite à l’écran');
            $table->boolean('acces_refuse')->default(false)->comment('Mot de passe ou autorisation refusés : à reconnecter');
            $table->string('erreur', 500)->nullable();
            $table->timestamp('erreur_le')->nullable();
        });

        DB::table('boites_mail')->whereNotNull('derniere_releve_at')->update(['connectee_le' => DB::raw('derniere_releve_at')]);

        // Un même message reçu dans deux boîtes n'est rangé qu'une fois : on garde où se trouve l'autre exemplaire.
        Schema::create('courriels_copies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('courriel_id')->constrained('courriels')->cascadeOnDelete();
            $table->foreignId('boite_mail_id')->constrained('boites_mail')->cascadeOnDelete();
            $table->string('dossier', 100);
            $table->unsignedBigInteger('uid');
            $table->timestamps();

            $table->unique(['dossier', 'uid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriels_copies');
        Schema::table('boites_mail', fn (Blueprint $table) => $table->dropColumn(['dernier_uid', 'connectee_le', 'acces_refuse', 'erreur', 'erreur_le']));
    }
};
