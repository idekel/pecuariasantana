<?php

namespace Database\Factories;

use App\Enums\BirdDeathCause;
use App\Enums\BirdMovementType;
use App\Enums\BirdRemovalReason;
use App\Models\BirdMovement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BirdMovement>
 */
class BirdMovementFactory extends Factory
{
    /**
     * Define the model's default state: an addition of birds.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'user_id' => User::factory(),
            'type' => BirdMovementType::Addition,
            'quantity' => fake()->numberBetween(1, 100),
            'occurred_on' => fake()->date(),
            'note' => fake()->optional()->sentence(),
        ];
    }

    public function death(?BirdDeathCause $cause = null): static
    {
        return $this->state(fn () => [
            'type' => BirdMovementType::Death,
            'cause' => $cause ?? fake()->randomElement(BirdDeathCause::cases()),
        ]);
    }

    public function removal(?BirdRemovalReason $reason = null): static
    {
        return $this->state(fn () => [
            'type' => BirdMovementType::Removal,
            'reason' => $reason ?? fake()->randomElement(BirdRemovalReason::cases()),
        ]);
    }
}
