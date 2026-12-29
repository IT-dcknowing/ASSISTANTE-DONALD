<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('remplissages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 10)->comment('joint, drive ou sheet');
            $table->string('nom');
            $table->string('mime')->nullable();
            $table->string('lien', 500)->nullable();
            $table->foreignId('drive_id')->nullable()->constrained('drives_google')->nullOnDelete();
            $table->string('fichier_id')->nullable()->comment('Identifiant chez Google');
            $table->string('copie')->comment('Copie d’avant, sur le disque privé');
            $table->string('resultat')->nullable()->comment('Fichier rempli, sur le disque privé');
            $table->string('empreinte_apres', 64)->nullable();
            $table->longText('modifs')->comment('Cases écrites, avec ce qu’elles contenaient (chiffré)');
            $table->longText('vides')->comment('Cases laissées vides et pourquoi (chiffré)');
            $table->string('statut', 20)->default('propose')->index();
            $table->timestamp('fait_le')->nullable();
            $table->timestamp('annule_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remplissages');
    }
};
