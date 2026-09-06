<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Models\YieldRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_projects_owned_by_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->for($user, 'owner')->create();
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/projects');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $project->id)
            ->assertJsonPath('data.0.is_owner', true);
    }

    public function test_it_lists_projects_the_user_has_been_granted_access_to(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $project->grantAccessTo($collaborator, $owner);
        Sanctum::actingAs($collaborator);

        $response = $this->getJson('/api/projects');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $project->id)
            ->assertJsonPath('data.0.is_owner', false);
    }

    public function test_it_does_not_list_projects_the_user_has_no_access_to(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($stranger);

        $response = $this->getJson('/api/projects');

        $response->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_guest_cannot_list_projects(): void
    {
        $response = $this->getJson('/api/projects');

        $response->assertUnauthorized();
    }

    public function test_user_can_create_a_project(): void
    {
        $user = User::factory()->owner()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/projects', [
            'name' => 'Backyard Flock',
            'type' => 'hens',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Backyard Flock')
            ->assertJsonPath('data.type', 'hens')
            ->assertJsonPath('data.yield_unit', 'eggs')
            ->assertJsonPath('data.owner_id', $user->id)
            ->assertJsonPath('data.is_owner', true);
        $this->assertDatabaseHas('projects', [
            'user_id' => $user->id,
            'name' => 'Backyard Flock',
            'type' => 'hens',
        ]);
    }

    public function test_worker_cannot_create_a_project(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/projects', [
            'name' => 'Backyard Flock',
            'type' => 'hens',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_creating_a_project_requires_a_name_and_valid_type(): void
    {
        $user = User::factory()->owner()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/projects', [
            'type' => 'not_a_real_type',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['name', 'type']);
    }

    public function test_guest_cannot_create_a_project(): void
    {
        $response = $this->postJson('/api/projects', [
            'name' => 'Backyard Flock',
            'type' => 'hens',
        ]);

        $response->assertUnauthorized();
        $this->assertDatabaseCount('projects', 0);
    }

    public function test_owner_can_soft_delete_a_project(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->deleteJson("/api/projects/{$project->id}");

        $response->assertNoContent();
        $this->assertSoftDeleted('projects', ['id' => $project->id]);
    }

    public function test_soft_deleted_project_is_no_longer_listed(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/projects/{$project->id}")->assertNoContent();

        $this->getJson('/api/projects')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_collaborator_cannot_delete_a_project(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $project->grantAccessTo($collaborator, $owner);
        Sanctum::actingAs($collaborator);

        $response = $this->deleteJson("/api/projects/{$project->id}");

        $response->assertForbidden();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'deleted_at' => null]);
    }

    public function test_user_without_access_cannot_delete_a_project(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($stranger);

        $response = $this->deleteJson("/api/projects/{$project->id}");

        $response->assertForbidden();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'deleted_at' => null]);
    }

    public function test_guest_cannot_delete_a_project(): void
    {
        $project = Project::factory()->create();

        $response = $this->deleteJson("/api/projects/{$project->id}");

        $response->assertUnauthorized();
    }

    public function test_user_with_access_can_get_the_balance_between_sold_and_yielded_quantities(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->hens()->create();
        YieldRecord::factory()->for($project)->create(['quantity' => 10]);
        YieldRecord::factory()->for($project)->create(['quantity' => 5]);
        Sale::factory()->for($project)->create(['quantity' => 8]);
        Sanctum::actingAs($owner);

        $response = $this->getJson("/api/projects/{$project->id}/balance");

        $response->assertOk()
            ->assertJsonPath('project_id', $project->id)
            ->assertJsonPath('unit', 'eggs')
            ->assertJsonPath('total_yield', '15.00')
            ->assertJsonPath('total_sold', '8.00')
            ->assertJsonPath('difference', '7.00');
    }

    public function test_user_without_access_cannot_get_the_balance(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($stranger);

        $response = $this->getJson("/api/projects/{$project->id}/balance");

        $response->assertForbidden();
    }

    public function test_guest_cannot_get_the_balance(): void
    {
        $project = Project::factory()->create();

        $response = $this->getJson("/api/projects/{$project->id}/balance");

        $response->assertUnauthorized();
    }

    public function test_owner_can_assign_a_user_to_the_project_by_email(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/collaborators", [
            'email' => $collaborator->email,
        ]);

        $response->assertNoContent();
        $this->assertDatabaseHas('project_user', [
            'project_id' => $project->id,
            'user_id' => $collaborator->id,
        ]);
    }

    public function test_assigning_a_user_twice_is_idempotent(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $this->postJson("/api/projects/{$project->id}/collaborators", ['email' => $collaborator->email])->assertNoContent();
        $this->postJson("/api/projects/{$project->id}/collaborators", ['email' => $collaborator->email])->assertNoContent();

        $this->assertDatabaseCount('project_user', 1);
    }

    public function test_assigning_a_non_existent_user_returns_a_validation_error(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/collaborators", [
            'email' => 'nobody@example.com',
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
        $this->assertDatabaseCount('project_user', 0);
    }

    public function test_assigning_a_user_requires_a_valid_email(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/collaborators", []);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_owner_cannot_assign_themselves_to_the_project(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/projects/{$project->id}/collaborators", [
            'email' => $owner->email,
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_collaborator_cannot_assign_other_users_to_the_project(): void
    {
        $owner = User::factory()->create();
        $collaborator = User::factory()->create();
        $stranger = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        $project->grantAccessTo($collaborator, $owner);
        Sanctum::actingAs($collaborator);

        $response = $this->postJson("/api/projects/{$project->id}/collaborators", [
            'email' => $stranger->email,
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('project_user', [
            'project_id' => $project->id,
            'user_id' => $stranger->id,
        ]);
    }

    public function test_guest_cannot_assign_users_to_a_project(): void
    {
        $project = Project::factory()->create();
        $user = User::factory()->create();

        $response = $this->postJson("/api/projects/{$project->id}/collaborators", [
            'email' => $user->email,
        ]);

        $response->assertUnauthorized();
    }
}
