<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drives_google', fn (Blueprint $table) => $table->boolean('acces_refuse')->default(false)->comment('Autorisation refusée par Google : à reconnecter'));
    }

    public function down(): void
    {
        Schema::table('drives_google', fn (Blueprint $table) => $table->dropColumn('acces_refuse'));
    }
};
