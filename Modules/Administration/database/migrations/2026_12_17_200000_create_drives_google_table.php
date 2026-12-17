<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drives_google', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20)->default('cabinet');
            $table->string('libelle', 120);
            $table->string('email', 180)->nullable();
            $table->string('client_id', 255);
            $table->text('client_secret');
            $table->text('refresh_token');
            $table->string('dossier_id', 120)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drives_google');
    }
};
