<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriels', function (Blueprint $table): void {
            $table->text('explication')->nullable()->comment('Explication complète du message et de ses documents, chiffrée (APP_KEY)');
            $table->mediumText('documents')->nullable()->comment('Documents joints : lus ou non, et ce qu’ils disent, chiffré (APP_KEY)');
            $table->unsignedSmallInteger('documents_lus')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('courriels', fn (Blueprint $table) => $table->dropColumn(['explication', 'documents', 'documents_lus']));
    }
};
