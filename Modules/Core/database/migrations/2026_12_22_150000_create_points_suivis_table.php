<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('points_suivis', function (Blueprint $table): void {
            $table->id();
            $table->string('cle', 150)->unique();
            $table->unsignedSmallInteger('rappels')->default(0);
            $table->timestamp('dernier_rappel_le')->nullable();
            $table->timestamp('reporte_au')->nullable();
            $table->timestamp('clos_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('points_suivis');
    }
};
