<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appareils_alertes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20)->comment('navigateur | android');
            $table->string('nom', 100);
            $table->string('empreinte', 64)->unique()->comment('SHA-256 de l’adresse de notification ou du jeton');
            $table->text('adresse')->nullable()->comment('Chiffré (APP_KEY)');
            $table->text('cle_publique')->nullable()->comment('Chiffré (APP_KEY)');
            $table->text('secret')->nullable()->comment('Chiffré (APP_KEY)');
            $table->dateTime('actif_le')->nullable()->comment('Dernier contact réussi avec l’appareil');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appareils_alertes');
    }
};
