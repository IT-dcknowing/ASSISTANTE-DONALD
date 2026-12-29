<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('code_mail_adresse', 180)->nullable()->comment('Où part le code de connexion');
            $table->timestamp('code_mail_actif_le')->nullable()->comment('Vide : code par mail désactivé');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['code_mail_adresse', 'code_mail_actif_le']));
    }
};
