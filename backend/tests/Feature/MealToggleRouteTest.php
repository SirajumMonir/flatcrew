<?php

namespace Tests\Feature;

use App\Models\Flat;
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
        Carbon::setTestNow(Carbon::parse('2026-12-07 00:55:00', 'Asia/Dhaka'));
        $flat = Flat::factory()->create();

        $manager = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager']);
        $member = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member']);

        // Manager direct toggle applies immediately on exact local YYYY-MM-DD date
        Sanctum::actingAs($manager);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'breakfast', 'date' => '2026-12-07'])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'applied')
            ->assertJsonPath('meal.date', '2026-12-07')
            ->assertJsonPath('meal.morning_meal', false)
            ->assertJsonPath('meal.noon_meal', true)
            ->assertJsonPath('meal.night_meal', true);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'breakfast', 'date' => '2026-12-07'])
            ->assertOk()
            ->assertJsonPath('meal.morning_meal', true);

        // Member toggle submits pending approval request (202) with exact local YYYY-MM-DD date (no cutoff block)
        Sanctum::actingAs($member);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'dinner', 'date' => '2026-12-07'])
            ->assertStatus(202)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('mode', 'requested')
            ->assertJsonPath('meal_request.date', '2026-12-07')
            ->assertJsonPath('meal_request.meal_slot', 'night_meal')
            ->assertJsonPath('meal_request.requested_state', false)
            ->assertJsonPath('meal_request.status', 'pending');
    }

    public function test_manager_can_update_backdated_meals_and_filter_by_month(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 00:55:00', 'Asia/Dhaka'));
        $flat = Flat::factory()->create();
        $manager = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager']);
        $member = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member']);

        Sanctum::actingAs($member);
        $this->postJson('/api/meals/toggle', ['meal_type' => 'snack'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['meal_type']);

        // Manager updates back-dated meal 5 days prior for a member in the same flat
        Sanctum::actingAs($manager);
        $this->postJson('/api/meals', [
            'user_id' => $member->id,
            'date' => '2026-12-02',
            'morning_meal' => false,
            'noon_meal' => true,
            'night_meal' => false,
        ])->assertOk()
            ->assertJsonPath('meal.date', '2026-12-02')
            ->assertJsonPath('meal.morning_meal', false)
            ->assertJsonPath('meal.noon_meal', true)
            ->assertJsonPath('meal.night_meal', false);

        // Month filter + per_page query for matrix roster
        $this->getJson('/api/meals?month_year=2026-12&per_page=500')
            ->assertOk()
            ->assertJsonCount(1, 'meals.data');

        $this->getJson('/api/meals?month_year=2026-11&per_page=500')
            ->assertOk()
            ->assertJsonCount(0, 'meals.data');
    }
}
