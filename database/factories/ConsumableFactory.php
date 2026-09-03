<?php

namespace Database\Factories;

use App\Models\Consumable;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consumable>
 */
class ConsumableFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'name' => fake()->randomElement(['Feed', 'Chlorine', 'Vitamins', 'Bedding', 'Vaccine']),
            'unit' => fake()->randomElement(['kg', 'L', 'bags', 'units']),
            'quantity' => fake()->randomFloat(3, 0, 500),
        ];
    }

    /**
     * Indicate that the consumable has no stock on hand.
     */
    public function empty(): static
    {
        return $this->state(fn (array $attributes) => [
            'quantity' => 0,
        ]);
    }
}
