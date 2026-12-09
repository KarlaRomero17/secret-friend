<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->foreignId('giver_participant_id');
            $table->foreignId('receiver_participant_id');
            $table->timestamps();

            $table->foreign(['giver_participant_id', 'draw_id'], 'assignments_giver_draw_fk')
                ->references(['id', 'draw_id'])
                ->on('participants')
                ->cascadeOnDelete();

            $table->foreign(['receiver_participant_id', 'draw_id'], 'assignments_receiver_draw_fk')
                ->references(['id', 'draw_id'])
                ->on('participants')
                ->cascadeOnDelete();

            $table->unique(['draw_id', 'giver_participant_id'], 'assignments_draw_giver_unique');
            $table->unique(['draw_id', 'receiver_participant_id'], 'assignments_draw_receiver_unique');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE assignments ADD CONSTRAINT assignments_not_self_check '.
                'CHECK (giver_participant_id <> receiver_participant_id)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};
