<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boites_mail', function (Blueprint $table): void {
            $table->boolean('en_attente')->default(false)->comment('Serveur pas encore connu : rien à faire pour le propriétaire');
            $table->timestamp('oauth_expire_le')->nullable()->comment('Fin de l’autorisation, seulement si Google l’annonce');
        });
    }

    public function down(): void
    {
        Schema::table('boites_mail', fn (Blueprint $table) => $table->dropColumn(['en_attente', 'oauth_expire_le']));
    }
};
