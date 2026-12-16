<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memoire_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('nom', 120);
            $table->string('slug', 140)->unique();
            $table->string('description', 255)->nullable();
            $table->string('icone', 40)->default('dossier');
            $table->timestamps();
        });

        Schema::create('memoire_entrees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('categorie_id')->constrained('memoire_categories')->cascadeOnDelete();
            $table->string('identifiant', 60)->unique();
            $table->string('source', 140)->nullable()->index();
            $table->string('titre', 180);
            $table->longText('contenu');
            $table->string('fichier_txt', 255)->nullable();
            $table->boolean('actif')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memoire_entrees');
        Schema::dropIfExists('memoire_categories');
    }
};
