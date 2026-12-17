<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages_whatsapp', function (Blueprint $table): void {
            $table->id();
            $table->string('direction', 16)->default('entrant');
            $table->string('numero', 30)->index();
            $table->string('nom_contact', 120)->nullable();
            $table->string('message_id', 120)->nullable();
            $table->string('type', 30)->default('text');
            $table->text('contenu');
            $table->boolean('est_proprietaire')->default(false);
            $table->timestamp('recu_le')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_whatsapp');
    }
};
