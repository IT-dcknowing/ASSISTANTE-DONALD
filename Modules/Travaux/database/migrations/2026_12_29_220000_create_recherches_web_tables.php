<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recherches_regulieres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('question');
            $table->string('type', 20)->default('fiscal');
            $table->json('jours')->comment('1 = lundi … 7 = dimanche');
            $table->string('heure', 5);
            $table->boolean('actif')->default(true);
            $table->timestamp('prochaine_le')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('recherches_web', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reguliere_id')->nullable()->constrained('recherches_regulieres')->nullOnDelete();
            $table->text('question');
            $table->string('type', 20)->default('fiscal');
            $table->date('depuis')->nullable();
            $table->string('statut', 20)->default('en_attente')->index();
            $table->json('fiches')->nullable()->comment('Éléments trouvés, contrôlés contre leurs sources');
            $table->text('bilan')->nullable()->comment('Ce qui n’a pas été trouvé ou pas pu être lu');
            $table->unsignedSmallInteger('ecartees')->default(0)->comment('Éléments retirés faute de source');
            $table->text('erreur')->nullable();
            $table->unsignedInteger('cout_centimes')->default(0)->comment('Estimation au prix public, en cents de dollar');
            $table->timestamp('debut_at')->nullable();
            $table->timestamp('fin_at')->nullable();
            $table->timestamp('vue_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recherches_web');
        Schema::dropIfExists('recherches_regulieres');
    }
};
