<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courriels', function (Blueprint $table) {
            $table->id();
            $table->string('dossier', 100)->default('INBOX');
            $table->unsignedBigInteger('uid')->comment('UID IMAP dans le dossier');
            $table->string('message_id', 255)->nullable()->index();
            $table->string('expediteur_nom', 255)->nullable();
            $table->string('expediteur_email', 255)->index();
            $table->text('destinataires')->nullable();
            $table->string('sujet', 500)->nullable();
            $table->timestamp('recu_le')->nullable()->index();
            $table->string('extrait', 300)->nullable();
            $table->longText('corps')->nullable()->comment('Chiffré (APP_KEY)');
            $table->text('resume')->nullable()->comment('Résumé rédigé par Donalde');
            $table->timestamps();

            $table->unique(['dossier', 'uid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courriels');
    }
};
