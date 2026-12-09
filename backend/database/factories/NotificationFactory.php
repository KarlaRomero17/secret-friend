<?php

namespace Database\Factories;

use App\Enums\NotificationStatus;
use App\Models\Assignment;
use App\Models\Draw;
use App\Models\Notification;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Notification>
 */
class NotificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'draw_id' => Draw::factory(),
            'participant_id' => fn (array $attributes) => Participant::factory()->create([
                'draw_id' => $attributes['draw_id'],
            ]),
            'assignment_id' => fn (array $attributes) => Assignment::factory()->create([
                'draw_id' => $attributes['draw_id'],
                'giver_participant_id' => $attributes['participant_id'],
            ]),
            'status' => NotificationStatus::Pending,
            'channel' => 'whatsapp',
            'provider_message_id' => null,
            'error_message' => null,
            'attempts' => 0,
            'sent_at' => null,
            'delivered_at' => null,
            'read_at' => null,
        ];
    }

    public function sent(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => NotificationStatus::Sent,
            'channel' => 'whatsapp',
            'provider_message_id' => 'wamid.'.Str::uuid(),
            'sent_at' => now(),
        ]);
    }
}
