<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->string('google_calendrier')->nullable()->after('google_event_id')->comment('Calendrier Google où vit l’événement');
            $table->unsignedTinyInteger('google_compte')->default(1)->after('google_calendrier')->comment('1 : compte principal, 2 : compte secondaire');
            $table->unsignedBigInteger('tache_id')->nullable()->after('source')->index()->comment('Tâche placée ici par le plan du jour');
        });
    }

    public function down(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->dropColumn(['google_calendrier', 'google_compte', 'tache_id']);
        });
    }
};
