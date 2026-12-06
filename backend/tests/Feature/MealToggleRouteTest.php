<?php

namespace Tests\Feature;

use App\Models\Flat;
use App\Models\MessSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MealToggleRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_meal_toggle_route_requires_authentication(): void
    {
        $response = $this->postJson('/api/meals/toggle', [
            'meal_type' => 'breakfast',
        ]);

        $response->assertUnauthorized();
    }

    public function test_manager_can_toggle_meals_directly_and_member_creates_pending_request(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00'));
        $flat = Flat::factory()->create();
        MessSetting::create([
            'flat_id' => $flat->id,
            'meal_cutoff_time' => '21:00:00',
        ]);

        $manager = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager']);
        $member = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member']);

        // Manager direct toggle applies immediately
        Sanctum::actingAs($manager);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'breakfast'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'applied')
            ->assertJsonPath('meal.morning_meal', false)
            ->assertJsonPath('meal.noon_meal', true)
            ->assertJsonPath('meal.night_meal', true);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'breakfast'])
            ->assertOk()
            ->assertJsonPath('meal.morning_meal', true);

        // Member toggle submits pending approval request (202)
        Sanctum::actingAs($member);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'dinner'])
            ->assertStatus(202)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('mode', 'requested')
            ->assertJsonPath('meal_request.meal_slot', 'night_meal')
            ->assertJsonPath('meal_request.requested_state', false)
            ->assertJsonPath('meal_request.status', 'pending');
    }

    public function test_cutoff_time_blocks_member_but_allows_manager_and_rejects_invalid_meal_type(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 22:00:00'));
        $flat = Flat::factory()->create();
        MessSetting::create([
            'flat_id' => $flat->id,
            'meal_cutoff_time' => '21:00:00',
        ]);

        $member = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member']);
        Sanctum::actingAs($member);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'lunch'])
            ->assertStatus(400)
            ->assertJsonPath('status', 'error');

        $this->postJson('/api/meals/toggle', ['meal_type' => 'snack'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['meal_type']);

        $manager = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager']);
        Sanctum::actingAs($manager);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'lunch'])
            ->assertOk()
            ->assertJsonPath('meal.noon_meal', false);

        // Month filter + per_page query for matrix roster
        $this->getJson('/api/meals?month_year=2026-12&per_page=500')
            ->assertOk()
            ->assertJsonCount(1, 'meals.data');

        $this->getJson('/api/meals?month_year=2026-11&per_page=500')
            ->assertOk()
            ->assertJsonCount(0, 'meals.data');
    }
}
