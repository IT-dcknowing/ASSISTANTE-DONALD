<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages_donalde', function (Blueprint $table) {
            $table->mediumText('contenu')->change();
            $table->json('pieces')->nullable()->after('contenu')->comment('PDF et images transmis à Claude : nom, chemin, type');
        });
    }

    /**
     * La colonne contenu garde sa taille : la réduire couperait des messages.
     */
    public function down(): void
    {
        Schema::table('messages_donalde', function (Blueprint $table) {
            $table->dropColumn('pieces');
        });
    }
};
