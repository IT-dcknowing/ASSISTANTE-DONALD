<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('canal')->comment('Compte qui a ouvert la discussion')->constrained('users')->nullOnDelete();
            $table->string('conteneur', 100)->nullable()->after('user_id')->comment('Espace d\'analyse de la discussion chez Anthropic');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn('conteneur');
        });
    }
};
