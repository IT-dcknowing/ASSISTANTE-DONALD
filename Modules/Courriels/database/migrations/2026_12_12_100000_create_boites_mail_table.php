<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boites_mail', function (Blueprint $table): void {
            $table->id();
            $table->string('fournisseur', 20)->default('dck');
            $table->string('libelle', 100);
            $table->string('serveur', 150);
            $table->unsignedSmallInteger('port')->default(993);
            $table->string('identifiant', 180);
            $table->text('mot_de_passe');
            $table->string('dossier', 80)->default('INBOX');
            $table->boolean('actif')->default(true);
            $table->timestamp('derniere_releve_at')->nullable();
            $table->timestamps();
        });

        Schema::table('courriels', function (Blueprint $table): void {
            $table->foreignId('boite_mail_id')->nullable()->after('id')->constrained('boites_mail')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courriels', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('boite_mail_id');
        });
        Schema::dropIfExists('boites_mail');
    }
};
