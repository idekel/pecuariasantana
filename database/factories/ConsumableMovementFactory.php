<?php

namespace Database\Factories;

use App\Enums\ConsumableMovementType;
use App\Models\Consumable;
use App\Models\ConsumableMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsumableMovement>
 */
class ConsumableMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'consumable_id' => Consumable::factory(),
            'user_id' => User::factory(),
            'type' => fake()->randomElement(ConsumableMovementType::cases()),
            'quantity' => fake()->randomFloat(3, 1, 100),
            'note' => fake()->optional()->sentence(),
        ];
    }
}
