<?php

namespace Database\Factories;

use App\Models\Draw;
use App\Models\DrawExclusion;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DrawExclusion>
 */
class DrawExclusionFactory extends Factory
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
            'excluded_participant_id' => fn (array $attributes) => Participant::factory()->create([
                'draw_id' => $attributes['draw_id'],
            ]),
        ];
    }
}
