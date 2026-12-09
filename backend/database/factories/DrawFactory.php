<?php

namespace Database\Factories;

use App\Enums\DrawStatus;
use App\Models\Draw;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Draw>
 */
class DrawFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => rtrim(fake()->sentence(3), '.'),
            'description' => fake()->optional()->paragraph(),
            'event_date' => fake()->dateTimeBetween('+7 days', '+60 days')->format('Y-m-d'),
            'budget' => fake()->randomFloat(2, 10, 100),
            'status' => DrawStatus::Draft,
            'drawn_at' => null,
        ];
    }

    public function prepared(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DrawStatus::Prepared,
        ]);
    }

    public function drawn(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => DrawStatus::Drawn,
            'drawn_at' => now(),
        ]);
    }
}
