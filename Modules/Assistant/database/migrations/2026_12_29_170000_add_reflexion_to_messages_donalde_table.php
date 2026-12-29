<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages_donalde', function (Blueprint $table) {
            $table->mediumText('reflexion')->nullable()->after('actions')->comment('Réflexion montrée avec la réponse (chiffrée)');
        });
    }

    public function down(): void
    {
        Schema::table('messages_donalde', function (Blueprint $table) {
            $table->dropColumn('reflexion');
        });
    }
};
