<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draw_exclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id');
            $table->foreignId('excluded_participant_id');
            $table->timestamps();

            $table->foreign(['participant_id', 'draw_id'], 'draw_exclusions_participant_draw_fk')
                ->references(['id', 'draw_id'])
                ->on('participants')
                ->cascadeOnDelete();

            $table->foreign(['excluded_participant_id', 'draw_id'], 'draw_exclusions_excluded_draw_fk')
                ->references(['id', 'draw_id'])
                ->on('participants')
                ->cascadeOnDelete();

            $table->unique(
                ['draw_id', 'participant_id', 'excluded_participant_id'],
                'draw_exclusions_unique'
            );
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE draw_exclusions ADD CONSTRAINT draw_exclusions_not_self_check '.
                'CHECK (participant_id <> excluded_participant_id)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('draw_exclusions');
    }
};
