<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Sale;
use App\Models\User;
use App\Models\YieldRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProjectUnsoldValueTest extends TestCase
{
    use RefreshDatabase;

    private function seedHensProject(User $owner): Project
    {
        $project = Project::factory()->for($owner, 'owner')->hens()->create();
        YieldRecord::factory()->for($project)->create(['quantity' => 100, 'produced_on' => '2026-11-01']);
        YieldRecord::factory()->for($project)->create(['quantity' => 50, 'produced_on' => '2026-11-20']);
        YieldRecord::factory()->for($project)->create(['quantity' => 30, 'produced_on' => '2026-12-05']);
        Sale::factory()->for($project)->create(['quantity' => 60, 'amount' => 600, 'sold_on' => '2026-11-10']);
        Sale::factory()->for($project)->create(['quantity' => 40, 'amount' => 480, 'sold_on' => '2026-11-25']);
        Sale::factory()->for($project)->create(['quantity' => 20, 'amount' => 300, 'sold_on' => '2026-12-06']);

        return $project;
    }

    public function test_unsold_value_is_the_product_left_at_the_end_date_at_average_sale_price(): void
    {
        $owner = User::factory()->create();
        $project = $this->seedHensProject($owner);
        Sanctum::actingAs($owner);

        // Up to Nov 30: 150 produced, 100 sold for 1,080 (10.80 each), so 50 left worth 540.
        $this->getJson("/api/projects/{$project->id}/unsold-value?end_date=2026-11-30")
            ->assertOk()
            ->assertJsonPath('unit', 'eggs')
            ->assertJsonPath('unsold_quantity', 50)
            ->assertJsonPath('average_price', 10.8)
            ->assertJsonPath('value', 540);
    }

    public function test_later_end_date_counts_later_yields_and_sales_once(): void
    {
        $owner = User::factory()->create();
        $project = $this->seedHensProject($owner);
        Sanctum::actingAs($owner);

        // Up to Dec 31: 180 produced, 120 sold for 1,380 (11.50 each), so 60 left worth 690.
        $this->getJson("/api/projects/{$project->id}/unsold-value?end_date=2026-12-31")
            ->assertOk()
            ->assertJsonPath('unsold_quantity', 60)
            ->assertJsonPath('value', 690);
    }

    public function test_selling_more_than_was_recorded_as_produced_leaves_nothing_unsold(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        YieldRecord::factory()->for($project)->create(['quantity' => 10, 'produced_on' => '2026-11-01']);
        Sale::factory()->for($project)->create(['quantity' => 15, 'amount' => 150, 'sold_on' => '2026-11-02']);
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/unsold-value?end_date=2026-11-30")
            ->assertOk()
            ->assertJsonPath('unsold_quantity', 0)
            ->assertJsonPath('value', 0);
    }

    public function test_unsold_product_without_any_sales_has_no_value(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        YieldRecord::factory()->for($project)->create(['quantity' => 10, 'produced_on' => '2026-11-01']);
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/unsold-value?end_date=2026-11-30")
            ->assertOk()
            ->assertJsonPath('unsold_quantity', 10)
            ->assertJsonPath('value', 0);
    }

    public function test_unsold_value_requires_an_end_date(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/unsold-value")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['end_date']);
    }

    public function test_user_without_access_cannot_get_unsold_value(): void
    {
        $project = Project::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/projects/{$project->id}/unsold-value?end_date=2026-11-30")->assertForbidden();
    }
}
