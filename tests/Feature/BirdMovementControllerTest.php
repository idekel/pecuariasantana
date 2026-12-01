<?php

namespace Tests\Feature;

use App\Enums\BirdDeathCause;
use App\Enums\BirdRemovalReason;
use App\Models\BirdMovement;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BirdMovementControllerTest extends TestCase
{
    use RefreshDatabase;

    private function projectWithBirds(User $owner, int $birds): Project
    {
        $project = Project::factory()->for($owner, 'owner')->create();

        if ($birds > 0) {
            BirdMovement::factory()->for($project)->create(['user_id' => $owner->id, 'quantity' => $birds]);
        }

        return $project;
    }

    public function test_user_with_access_can_add_birds(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 10);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 25,
            'occurred_on' => '2026-11-28',
            'note' => 'Chicks from hatchery',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'addition')
            ->assertJsonPath('data.quantity', 25)
            ->assertJsonPath('data.occurred_on', '2026-11-28')
            ->assertJsonPath('data.note', 'Chicks from hatchery')
            ->assertJsonPath('data.cost', null)
            ->assertJsonPath('bird_count', 35);
        $this->assertDatabaseHas('bird_movements', [
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'type' => 'addition',
            'quantity' => 25,
            'occurred_on' => '2026-11-28',
        ]);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_adding_birds_stores_their_cost_without_recording_an_expense(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 20,
            'occurred_on' => '2026-11-28',
            'cost' => 60.5,
        ]);

        $response->assertCreated()->assertJsonPath('data.cost', 60.5);
        $this->assertDatabaseHas('bird_movements', ['project_id' => $project->id, 'cost' => 60.5]);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_adding_birds_can_record_an_expense_for_their_cost(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 20,
            'occurred_on' => '2026-11-27',
            'cost' => 60.5,
            'record_expense' => true,
            'expense_type' => 'other',
            'expense_incurred_on' => '2026-11-28',
            'expense_comment' => '20 aves',
        ]);

        $response->assertCreated()->assertJsonPath('bird_count', 20);
        $this->assertDatabaseHas('expenses', [
            'project_id' => $project->id,
            'user_id' => $owner->id,
            'amount' => 60.5,
            'type' => 'other',
            'incurred_on' => '2026-11-28',
            'comment' => '20 aves',
        ]);
    }

    public function test_bird_expense_defaults_to_the_arrival_date_and_an_english_comment(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 12,
            'occurred_on' => '2026-11-20',
            'cost' => 30,
            'record_expense' => true,
            'expense_type' => 'other',
        ])->assertCreated();

        $this->assertDatabaseHas('expenses', [
            'project_id' => $project->id,
            'incurred_on' => '2026-11-20',
            'comment' => '12 birds',
        ]);
    }

    public function test_recording_an_expense_for_added_birds_requires_cost_and_expense_type(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 5,
            'occurred_on' => '2026-11-28',
            'record_expense' => true,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['cost', 'expense_type']);
        $this->assertDatabaseCount('bird_movements', 0);
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_user_with_access_can_record_deaths_with_a_cause(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 30);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/deaths", [
            'quantity' => 3,
            'occurred_on' => '2026-11-29',
            'cause' => 'predator',
            'note' => 'Fox got into the coop',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'death')
            ->assertJsonPath('data.quantity', 3)
            ->assertJsonPath('data.cause', 'predator')
            ->assertJsonPath('data.reason', null)
            ->assertJsonPath('bird_count', 27);
        $this->assertDatabaseHas('bird_movements', [
            'project_id' => $project->id,
            'type' => 'death',
            'quantity' => 3,
            'cause' => 'predator',
            'occurred_on' => '2026-11-29',
        ]);
    }

    public function test_deaths_require_a_known_cause(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 30);
        Sanctum::actingAs($owner);

        $this->postJson("/api/projects/{$project->id}/birds/deaths", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cause']);

        $this->postJson("/api/projects/{$project->id}/birds/deaths", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
            'cause' => 'old_age',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cause']);

        $this->assertSame(30, $project->birdCount());
    }

    public function test_user_with_access_can_remove_birds_with_a_reason(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 30);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/removals", [
            'quantity' => 10,
            'occurred_on' => '2026-11-29',
            'reason' => 'sold',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.type', 'removal')
            ->assertJsonPath('data.reason', 'sold')
            ->assertJsonPath('data.cause', null)
            ->assertJsonPath('bird_count', 20);
    }

    public function test_removals_require_a_known_reason(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 30);
        Sanctum::actingAs($owner);

        $this->postJson("/api/projects/{$project->id}/birds/removals", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
            'reason' => 'escaped',
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason']);

        $this->assertSame(30, $project->birdCount());
    }

    public function test_deaths_cannot_take_the_count_below_zero(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 5);
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/birds/deaths", [
            'quantity' => 6,
            'occurred_on' => '2026-11-29',
            'cause' => 'disease',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->assertDatabaseCount('bird_movements', 1);
        $this->assertSame(5, $project->birdCount());
    }

    public function test_removals_cannot_take_the_count_below_zero(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 5);
        BirdMovement::factory()->for($project)->death()->create(['user_id' => $owner->id, 'quantity' => 2]);
        Sanctum::actingAs($owner);

        $this->postJson("/api/projects/{$project->id}/birds/removals", [
            'quantity' => 4,
            'occurred_on' => '2026-11-29',
            'reason' => 'culled',
        ])->assertUnprocessable()->assertJsonValidationErrors(['quantity']);

        $this->postJson("/api/projects/{$project->id}/birds/removals", [
            'quantity' => 3,
            'occurred_on' => '2026-11-29',
            'reason' => 'culled',
        ])->assertCreated()->assertJsonPath('bird_count', 0);
    }

    public function test_quantity_must_be_a_positive_whole_number(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        foreach ([0, -3, 1.5, null] as $quantity) {
            $this->postJson("/api/projects/{$project->id}/birds/additions", [
                'quantity' => $quantity,
                'occurred_on' => '2026-11-29',
            ])->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        }

        $this->assertDatabaseCount('bird_movements', 0);
    }

    public function test_movements_require_a_date(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 5,
        ])->assertUnprocessable()->assertJsonValidationErrors(['occurred_on']);
    }

    public function test_summary_reports_the_current_count_and_totals(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 100);
        BirdMovement::factory()->for($project)->create(['user_id' => $owner->id, 'quantity' => 20]);
        BirdMovement::factory()->for($project)->death(BirdDeathCause::Heat)->create(['user_id' => $owner->id, 'quantity' => 4]);
        BirdMovement::factory()->for($project)->death(BirdDeathCause::Disease)->create(['user_id' => $owner->id, 'quantity' => 3]);
        BirdMovement::factory()->for($project)->removal(BirdRemovalReason::Slaughtered)->create(['user_id' => $owner->id, 'quantity' => 50]);
        BirdMovement::factory()->create(['quantity' => 999]);
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/birds")
            ->assertOk()
            ->assertExactJson(['data' => [
                'project_id' => $project->id,
                'count' => 63,
                'added' => 120,
                'died' => 7,
                'removed' => 50,
            ]]);
    }

    public function test_summary_of_a_project_without_birds_is_zero(): void
    {
        $owner = User::factory()->create();
        $project = $this->projectWithBirds($owner, 0);
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/birds")
            ->assertOk()
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.added', 0);
    }

    public function test_history_lists_the_projects_movements_newest_first(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $older = BirdMovement::factory()->for($project)->create(['occurred_on' => '2026-11-01']);
        $newer = BirdMovement::factory()->for($project)->death()->create(['occurred_on' => '2026-11-15', 'quantity' => 1]);
        $sameDayLater = BirdMovement::factory()->for($project)->removal()->create(['occurred_on' => '2026-11-15', 'quantity' => 1]);
        BirdMovement::factory()->create();
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/birds/movements")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $sameDayLater->id)
            ->assertJsonPath('data.1.id', $newer->id)
            ->assertJsonPath('data.2.id', $older->id);
    }

    public function test_collaborator_can_record_bird_movements(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = $this->projectWithBirds($owner, 10);
        $project->grantAccessTo($collaborator, $owner);
        Sanctum::actingAs($collaborator);

        $this->postJson("/api/projects/{$project->id}/birds/deaths", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
            'cause' => 'unknown',
        ])->assertCreated();

        $this->assertDatabaseHas('bird_movements', [
            'project_id' => $project->id,
            'user_id' => $collaborator->id,
            'type' => 'death',
        ]);
    }

    public function test_user_without_access_cannot_see_or_record_birds(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = $this->projectWithBirds($owner, 10);
        Sanctum::actingAs($stranger);

        $this->getJson("/api/projects/{$project->id}/birds")->assertForbidden();
        $this->getJson("/api/projects/{$project->id}/birds/movements")->assertForbidden();
        $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
        ])->assertForbidden();
        $this->postJson("/api/projects/{$project->id}/birds/deaths", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
            'cause' => 'heat',
        ])->assertForbidden();
        $this->postJson("/api/projects/{$project->id}/birds/removals", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
            'reason' => 'sold',
        ])->assertForbidden();

        $this->assertDatabaseCount('bird_movements', 1);
    }

    public function test_guest_cannot_record_birds(): void
    {
        $project = Project::factory()->create();

        $this->postJson("/api/projects/{$project->id}/birds/additions", [
            'quantity' => 1,
            'occurred_on' => '2026-11-29',
        ])->assertUnauthorized();
    }
}
