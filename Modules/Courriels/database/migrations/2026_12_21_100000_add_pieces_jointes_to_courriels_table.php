<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriels', function (Blueprint $table): void {
            $table->json('pieces_jointes')->nullable()->after('resume');
        });
    }

    public function down(): void
    {
        Schema::table('courriels', function (Blueprint $table): void {
            $table->dropColumn('pieces_jointes');
        });
    }
};
