<?php

namespace Tests\Feature;

use App\Models\Consumable;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsumableControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_access_can_list_consumables_for_a_project(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Consumable::factory()->for($project)->create(['name' => 'Chlorine']);
        Consumable::factory()->for($project)->create(['name' => 'Feed']);
        Sanctum::actingAs($owner);

        $response = $this->getJson("/api/projects/{$project->id}/consumables");

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Chlorine');
    }

    public function test_user_without_access_cannot_list_consumables(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($stranger);

        $response = $this->getJson("/api/projects/{$project->id}/consumables");

        $response->assertForbidden();
    }

    public function test_guest_cannot_list_consumables(): void
    {
        $project = Project::factory()->create();

        $response = $this->getJson("/api/projects/{$project->id}/consumables");

        $response->assertUnauthorized();
    }

    public function test_user_with_access_can_create_a_named_consumable(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Chlorine',
            'unit' => 'L',
            'quantity' => 20,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Chlorine')
            ->assertJsonPath('data.unit', 'L')
            ->assertJsonPath('data.quantity', 20);
        $this->assertDatabaseHas('consumables', [
            'project_id' => $project->id,
            'name' => 'Chlorine',
            'unit' => 'L',
            'quantity' => 20,
        ]);
    }

    public function test_creating_a_consumable_stores_its_cost_without_recording_an_expense(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Layer Feed',
            'quantity' => 10,
            'cost' => 85.5,
        ]);

        $response->assertCreated()->assertJsonPath('data.cost', 85.5);
        $this->assertDatabaseHas('consumables', ['name' => 'Layer Feed', 'cost' => 85.5]);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_creating_a_consumable_can_record_an_expense_for_its_cost(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Layer Feed',
            'quantity' => 10,
            'cost' => 85.5,
            'record_expense' => true,
            'expense_type' => 'feed',
            'expense_incurred_on' => '2026-11-30',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('expenses', [
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'amount' => 85.5,
            'type' => 'feed',
            'incurred_on' => '2026-11-30',
            'comment' => 'Layer Feed',
        ]);
    }

    public function test_recording_an_expense_for_a_consumable_requires_cost_and_expense_type(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Layer Feed',
            'record_expense' => true,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['cost', 'expense_type']);
        $this->assertDatabaseCount('consumables', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_creating_a_consumable_defaults_quantity_to_zero(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Vitamins',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.quantity', 0)
            ->assertJsonPath('data.unit', null);
    }

    public function test_collaborator_can_create_a_consumable(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $project->grantAccessTo($collaborator, $owner);
        Sanctum::actingAs($collaborator);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Feed',
        ]);

        $response->assertCreated();
    }

    public function test_creating_a_consumable_requires_a_name(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", []);

        $response->assertUnprocessable()->assertJsonValidationErrors(['name']);
    }

    public function test_user_without_access_cannot_create_a_consumable(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($stranger);

        $response = $this->postJson("/api/projects/{$project->id}/consumables", [
            'name' => 'Feed',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('consumables', 0);
    }

    public function test_user_with_access_can_view_a_consumable(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create();
        Sanctum::actingAs($owner);

        $response = $this->getJson("/api/consumables/{$consumable->id}");

        $response->assertOk()->assertJsonPath('data.id', $consumable->id);
    }

    public function test_user_with_access_can_rename_a_consumable(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['name' => 'Feed', 'unit' => 'kg']);
        Sanctum::actingAs($owner);

        $response = $this->patchJson("/api/consumables/{$consumable->id}", [
            'name' => 'Layer Feed',
            'unit' => 'bags',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.name', 'Layer Feed')
            ->assertJsonPath('data.unit', 'bags');
        $this->assertDatabaseHas('consumables', [
            'id' => $consumable->id,
            'name' => 'Layer Feed',
            'unit' => 'bags',
        ]);
    }

    public function test_user_can_update_a_consumables_cost(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['name' => 'Feed', 'cost' => 40]);
        Sanctum::actingAs($owner);

        $response = $this->patchJson("/api/consumables/{$consumable->id}", [
            'name' => 'Feed',
            'cost' => 55.25,
        ]);

        $response->assertOk()->assertJsonPath('data.cost', 55.25);
        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'cost' => 55.25]);
    }

    public function test_renaming_a_consumable_without_cost_keeps_its_cost(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create(['name' => 'Feed', 'cost' => 40]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/consumables/{$consumable->id}", ['name' => 'Layer Feed'])->assertOk();

        $this->assertDatabaseHas('consumables', ['id' => $consumable->id, 'name' => 'Layer Feed', 'cost' => 40]);
    }

    public function test_user_without_access_cannot_rename_a_consumable(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $consumable = Consumable::factory()->for($project)->create();
        Sanctum::actingAs($stranger);

        $response = $this->patchJson("/api/consumables/{$consumable->id}", [
            'name' => 'Hacked',
        ]);

        $response->assertForbidden();
    }
}
