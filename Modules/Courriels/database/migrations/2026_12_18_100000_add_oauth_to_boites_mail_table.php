<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boites_mail', function (Blueprint $table): void {
            $table->text('mot_de_passe')->nullable()->change();
            $table->text('oauth_refresh_token')->nullable()->after('mot_de_passe');
        });
    }

    public function down(): void
    {
        Schema::table('boites_mail', function (Blueprint $table): void {
            $table->dropColumn('oauth_refresh_token');
        });
    }
};
