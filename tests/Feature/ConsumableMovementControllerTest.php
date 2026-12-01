<?php

namespace Tests\Feature;

use App\Models\Consumable;
use App\Models\ConsumableMovement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsumableMovementControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_access_can_add_material_to_inventory(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 10]);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 5.5,
            'note' => 'Delivery from supplier',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'addition')
            ->assertJsonPath('data.quantity', 5.5)
            ->assertJsonPath('data.note', 'Delivery from supplier')
            ->assertJsonPath('data.consumable.quantity', 15.5);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'quantity' => 15.5]);
        $this->assertDatabaseHas('consumable_movements', [
            'consumable_id' => $consumable->id,
            'user_id' => $owner->id,
            'type' => 'addition',
            'quantity' => 5.5,
        ]);
    }

    public function test_adding_material_stores_its_cost_without_recording_an_expense(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 10]);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 5,
            'cost' => 42.5,
        ]);

        $response->assertCreated()->assertJsonPath('data.cost', 42.5);
        $this->assertDatabaseHas('consumable_movements', ['consumable_id' => $consumable->id, 'cost' => 42.5]);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_adding_material_can_record_an_expense_for_its_cost(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['name' => 'Layer Feed', 'quantity' => 10]);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 5,
            'cost' => 42.5,
            'record_expense' => true,
            'expense_type' => 'feed',
            'expense_incurred_on' => '2026-11-28',
        ]);

        $response->assertCreated()->assertJsonPath('data.consumable.quantity', 15);
        $this->assertDatabaseHas('expenses', [
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'amount' => 42.5,
            'type' => 'feed',
            'incurred_on' => '2026-11-28',
            'comment' => 'Layer Feed',
        ]);
    }

    public function test_recording_an_expense_for_added_material_requires_cost_and_expense_type(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 10]);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 5,
            'record_expense' => true,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['cost', 'expense_type']);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'quantity' => 10]);
        $this->assertDatabaseCount('consumable_movements', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_user_with_access_can_subtract_material_from_inventory(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 10]);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/subtractions", [
            'quantity' => 4,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'subtraction')
            ->assertJsonPath('data.consumable.quantity', 6);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'quantity' => 6]);
    }

    public function test_subtracting_more_than_is_in_stock_is_rejected(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 3]);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/subtractions", [
            'quantity' => 5,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'quantity' => 3]);
        $this->assertDatabaseCount('consumable_movements', 0);
    }

    public function test_movement_quantity_must_be_positive(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 0,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
    }

    public function test_collaborator_can_move_stock(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $project->grantAccessTo($collaborator, $owner);
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 0]);
        Sanctum::actingAs($collaborator);

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 12,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('consumable_movements', [
            'consumable_id' => $consumable->id,
            'user_id' => $collaborator->id,
        ]);
    }

    public function test_user_without_access_cannot_move_stock(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 10]);
        Sanctum::actingAs($stranger);

        $response = $this->postJson("/api/consumables/{$consumable->id}/subtractions", [
            'quantity' => 1,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('consumable_movements', 0);
    }

    public function test_guest_cannot_move_stock(): void
    {
        $consumable = Consumable::factory()->create();

        $response = $this->postJson("/api/consumables/{$consumable->id}/additions", [
            'quantity' => 1,
        ]);

        $response->assertUnauthorized();
    }

    public function test_user_with_access_can_list_movement_history(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create();
        ConsumableMovement::factory()->count(3)->for($consumable)->create();
        Sanctum::actingAs($owner);

        $response = $this->getJson("/api/consumables/{$consumable->id}/movements");

        $response->assertOk()->assertJsonCount(3, 'data');
    }
}
