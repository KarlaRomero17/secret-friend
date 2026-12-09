<?php

use App\Enums\DrawStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('draws', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('event_date');
            $table->decimal('budget', 12, 2)->nullable();
            $table->string('status', 20)->default(DrawStatus::Draft->value);
            $table->timestamp('drawn_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'draws_user_status_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE draws ADD CONSTRAINT draws_status_check '.
                "CHECK (status IN ('draft', 'prepared', 'drawn', 'notifying', 'finished'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('draws');
    }
};
