<?php

namespace Database\Factories;

use App\Models\Assignment;
use App\Models\Draw;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assignment>
 */
class AssignmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'draw_id' => Draw::factory(),
            'giver_participant_id' => fn (array $attributes) => Participant::factory()->create([
                'draw_id' => $attributes['draw_id'],
            ]),
            'receiver_participant_id' => fn (array $attributes) => Participant::factory()->create([
                'draw_id' => $attributes['draw_id'],
            ]),
        ];
    }
}
