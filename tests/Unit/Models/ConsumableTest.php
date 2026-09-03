<?php

namespace Tests\Unit\Models;

use App\Enums\ConsumableMovementType;
use App\Exceptions\InsufficientConsumableStockException;
use App\Models\Consumable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsumableTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_stock_increases_the_quantity_and_records_a_movement(): void
    {
        $user = User::factory()->create();
        $consumable = Consumable::factory()->create(['quantity' => 10]);

        $movement = $consumable->addStock($user, 4.5, 'Restock');

        $this->assertEquals(14.5, $consumable->fresh()->quantity);
        $this->assertEquals(ConsumableMovementType::Addition, $movement->type);
        $this->assertEquals(4.5, $movement->quantity);
        $this->assertEquals('Restock', $movement->note);
        $this->assertEquals($user->id, $movement->user_id);
    }

    public function test_subtracting_stock_decreases_the_quantity_and_records_a_movement(): void
    {
        $user = User::factory()->create();
        $consumable = Consumable::factory()->create(['quantity' => 10]);

        $movement = $consumable->subtractStock($user, 3);

        $this->assertEquals(7, $consumable->fresh()->quantity);
        $this->assertEquals(ConsumableMovementType::Subtraction, $movement->type);
        $this->assertEquals(3, $movement->quantity);
    }

    public function test_stock_can_be_drawn_down_to_exactly_zero(): void
    {
        $user = User::factory()->create();
        $consumable = Consumable::factory()->create(['quantity' => 5]);

        $consumable->subtractStock($user, 5);

        $this->assertEquals(0, $consumable->fresh()->quantity);
    }

    public function test_subtracting_more_than_available_throws_and_leaves_stock_untouched(): void
    {
        $user = User::factory()->create();
        $consumable = Consumable::factory()->create(['quantity' => 2]);

        try {
            $consumable->subtractStock($user, 5);
            $this->fail('Expected InsufficientConsumableStockException was not thrown.');
        } catch (InsufficientConsumableStockException) {
            // expected
        }

        $this->assertEquals(2, $consumable->fresh()->quantity);
        $this->assertDatabaseCount('consumable_movements', 0);
    }
}
