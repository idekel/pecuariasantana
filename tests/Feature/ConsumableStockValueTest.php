<?php

namespace Tests\Feature;

use App\Models\Consumable;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsumableStockValueTest extends TestCase
{
    use RefreshDatabase;

    private function stockValue(Project $project, string $start, string $end, ?string $timezone = null)
    {
        $query = http_build_query(array_filter(['start_date' => $start, 'end_date' => $end, 'timezone' => $timezone]));

        return $this->getJson("/api/projects/{$project->id}/consumables/stock-value?{$query}");
    }

    public function test_stock_value_reports_opening_closing_and_change_at_average_cost(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();

        $this->travelTo('2026-11-01 12:00:00');
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 0]);
        $consumable->addStock($owner, 10, null, 100);

        $this->travelTo('2026-11-10 12:00:00');
        $consumable->subtractStock($owner, 4);
        $this->travelBack();

        Sanctum::actingAs($owner);

        $this->stockValue($project, '2026-11-05', '2026-11-30')
            ->assertOk()
            ->assertJsonPath('opening_value', 100)
            ->assertJsonPath('closing_value', 60)
            ->assertJsonPath('change', -40);
    }

    public function test_stock_bought_during_the_range_adds_its_unused_value(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();

        $this->travelTo('2026-11-10 12:00:00');
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 0]);
        $consumable->addStock($owner, 10, null, 50);
        $this->travelBack();

        Sanctum::actingAs($owner);

        $this->stockValue($project, '2026-11-01', '2026-11-30')
            ->assertOk()
            ->assertJsonPath('opening_value', 0)
            ->assertJsonPath('closing_value', 50)
            ->assertJsonPath('change', 50);
    }

    public function test_average_cost_ignores_additions_without_a_cost(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();

        $this->travelTo('2026-11-10 12:00:00');
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 0]);
        $consumable->addStock($owner, 10, null, 100);
        $consumable->addStock($owner, 10, null, 200);
        $consumable->addStock($owner, 5);
        $this->travelBack();

        Sanctum::actingAs($owner);

        // 25 units on hand at (100 + 200) / 20 = 15 per unit.
        $this->stockValue($project, '2026-11-01', '2026-11-30')
            ->assertOk()
            ->assertJsonPath('closing_value', 375);
    }

    public function test_range_days_follow_the_given_timezone(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();

        // 23:00 on Nov 30 in Mexico City is already Dec 1 in UTC.
        $this->travelTo('2026-12-01 05:00:00');
        $consumable = Consumable::factory()->for($project)->create(['quantity' => 0]);
        $consumable->addStock($owner, 10, null, 80);
        $this->travelBack();

        Sanctum::actingAs($owner);

        $this->stockValue($project, '2026-11-01', '2026-11-30', 'America/Mexico_City')
            ->assertOk()
            ->assertJsonPath('closing_value', 80);
        $this->stockValue($project, '2026-11-01', '2026-11-30')
            ->assertOk()
            ->assertJsonPath('closing_value', 0);
    }

    public function test_stock_value_requires_a_valid_range(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs($owner);

        $this->getJson("/api/projects/{$project->id}/consumables/stock-value")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date', 'end_date']);
        $this->stockValue($project, '2026-11-01', '2026-11-30', 'Not/AZone')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone']);
    }

    public function test_user_without_access_cannot_get_stock_value(): void
    {
        $owner = User::factory()->create();
        $project = Project::factory()->for($owner, 'owner')->create();
        Sanctum::actingAs(User::factory()->create());

        $this->stockValue($project, '2026-11-01', '2026-11-30')->assertForbidden();
    }
}
