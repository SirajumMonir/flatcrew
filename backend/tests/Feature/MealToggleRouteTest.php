<?php

namespace Tests\Feature;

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

    public function test_authenticated_user_can_toggle_meals_without_404(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 10:00:00'));
        MessSetting::create(['meal_cutoff_time' => '21:00:00']);

        $member = User::factory()->create(['role' => 'member']);
        Sanctum::actingAs($member);

        // First toggle creates today's meal (default 1) and flips breakfast -> 0
        $offResponse = $this->postJson('/api/meals/toggle', [
            'meal_type' => 'breakfast',
        ]);

        $offResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('meal.morning_meal', false)
            ->assertJsonPath('meal.noon_meal', true)
            ->assertJsonPath('meal.night_meal', true);

        // Second toggle flips breakfast back -> 1
        $onResponse = $this->postJson('/api/meals/toggle', [
            'meal_type' => 'breakfast',
        ]);

        $onResponse->assertOk()
            ->assertJsonPath('meal.morning_meal', true);

        // Toggle dinner -> 0
        $dinnerOff = $this->postJson('/api/meals/toggle', [
            'meal_type' => 'dinner',
        ]);

        $dinnerOff->assertOk()
            ->assertJsonPath('meal.night_meal', false);
    }

    public function test_cutoff_time_blocks_member_but_allows_manager_and_rejects_invalid_meal_type(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 22:00:00'));
        MessSetting::create(['meal_cutoff_time' => '21:00:00']);

        $member = User::factory()->create(['role' => 'member']);
        Sanctum::actingAs($member);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'lunch'])
            ->assertStatus(400)
            ->assertJsonPath('status', 'error');

        $this->postJson('/api/meals/toggle', ['meal_type' => 'snack'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['meal_type']);

        $manager = User::factory()->create(['role' => 'manager']);
        Sanctum::actingAs($manager);

        $this->postJson('/api/meals/toggle', ['meal_type' => 'lunch'])
            ->assertOk()
            ->assertJsonPath('meal.noon_meal', false);
    }
}

