<?php

namespace Database\Factories;

use App\Models\Draw;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Participant>
 */
class ParticipantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'draw_id' => Draw::factory(),
            'name' => fake()->name(),
            'phone' => '+503'.str_pad(
                (string) fake()->unique()->numberBetween(1000000, 99999999),
                8,
                '0',
                STR_PAD_LEFT
            ),
        ];
    }
}
