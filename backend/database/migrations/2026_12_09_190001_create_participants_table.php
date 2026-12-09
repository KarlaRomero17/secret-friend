<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20);
            $table->timestamps();

            // Permite FK compuestas (id, draw_id) desde las tablas hijas.
            $table->unique(['id', 'draw_id'], 'participants_id_draw_unique');
            $table->unique(['draw_id', 'phone'], 'participants_draw_phone_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
    }
};
