<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memoire_entrees', function (Blueprint $table): void {
            $table->string('cle_base', 80)->nullable()->unique()->after('identifiant')->comment('Passage du document de base dont vient l’entrée');
            $table->char('empreinte_base', 64)->nullable()->after('cle_base')->comment('SHA-256 du texte chargé : différent, l’entrée a été corrigée');
        });
    }

    public function down(): void
    {
        Schema::table('memoire_entrees', function (Blueprint $table): void {
            $table->dropUnique(['cle_base']);
            $table->dropColumn(['cle_base', 'empreinte_base']);
        });
    }
};
