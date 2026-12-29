<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resumes_anciens_courriels', function (Blueprint $table): void {
            $table->id();
            $table->date('du');
            $table->date('au');
            $table->unsignedInteger('nombre')->comment('Messages couverts, envois automatiques compris');
            $table->longText('contenu')->comment('Chiffré : synthese, fait');
            $table->timestamp('fait_le');
            $table->timestamp('vu_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resumes_anciens_courriels');
    }
};
