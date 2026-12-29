<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taches_taskflow', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tache_id')->unique()->constrained('taches')->cascadeOnDelete();
            $table->unsignedBigInteger('taskflow_id')->nullable()->unique();
            $table->string('etat', 20)->index();
            $table->boolean('expresse')->default(false)->comment('Copie demandée expressément, quel que soit le pôle');
            $table->json('noms')->nullable()->comment('Collaborateurs cités, à reconnaître à l’envoi');
            $table->json('responsables')->nullable()->comment('Collaborateurs reconnus dans TASKFLOW');
            $table->json('reference')->nullable()->comment('Valeurs des deux côtés au dernier accord');
            $table->string('erreur')->nullable();
            $table->unsignedSmallInteger('essais')->default(0);
            $table->dateTime('tentee_at')->nullable()->comment('Création lancée, réponse jamais reçue');
            $table->dateTime('prochain_essai_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taches_taskflow');
    }
};
