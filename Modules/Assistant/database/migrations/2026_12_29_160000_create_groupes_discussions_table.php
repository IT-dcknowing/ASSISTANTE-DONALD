<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groupes_discussions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 60);
            $table->timestamps();

            $table->unique(['user_id', 'nom']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('groupe_id')->nullable()->after('user_id')->comment('Groupe où la discussion est rangée')->constrained('groupes_discussions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('groupe_id');
        });
        Schema::dropIfExists('groupes_discussions');
    }
};
