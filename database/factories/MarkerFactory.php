<?php

namespace Database\Factories;

use App\Enums\BaseSizeEnum;
use Database\Factories\Concerns\HasReleaseStatusStates;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Marker>
 */
class MarkerFactory extends Factory
{
    use HasReleaseStatusStates;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->word(),
            'base' => $this->faker->randomElement(BaseSizeEnum::cases()),
        ];
    }

    public function strategy(): static
    {
        return $this->state(['is_strategy' => true]);
    }
}
