<?php

use App\Enums\NotificationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('draw_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id');
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default(NotificationStatus::Pending->value);
            $table->string('whatsapp_message_id')->nullable()->unique();
            $table->text('error_message')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->foreign(['participant_id', 'draw_id'], 'notifications_participant_draw_fk')
                ->references(['id', 'draw_id'])
                ->on('participants')
                ->cascadeOnDelete();

            $table->unique(['draw_id', 'participant_id'], 'notifications_draw_participant_unique');
            $table->unique('assignment_id', 'notifications_assignment_unique');
            $table->index(['draw_id', 'status'], 'notifications_draw_status_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE notifications ADD CONSTRAINT notifications_status_check '.
                "CHECK (status IN ('pending', 'queued', 'sent', 'delivered', 'read', 'failed', 'simulated'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
