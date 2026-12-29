<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rapports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->index()->comment('briefing | relance | rapport | preparation');
            $table->date('jour')->index();
            $table->string('titre');
            $table->text('introduction')->nullable()->comment('Mot de Donalde (rédigé par le moteur si disponible)');
            $table->json('rubriques');
            $table->unsignedBigInteger('conversation_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rapports');
    }
};
