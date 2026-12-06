<?php

namespace Tests\Feature;

use App\Models\Flat;
use App\Models\FlatJoinRequest;
use App\Models\Meal;
use App\Models\MealRequest;
use App\Models\Message;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MultiTenantIsolationAndMealApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_onboarding_create_flat_and_join_by_flat_code_flow(): void
    {
        // 1. Create New Flat -> generates FC-XXXXXX invite code and assigns manager
        $createRes = $this->postJson('/api/register', [
            'mode' => 'create',
            'flat_name' => 'Cyber Tower 404',
            'name' => 'Alice Creator',
            'email' => 'alice@flatcrew.test',
            'room_no' => '404',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('user.role', 'manager')
            ->assertJsonPath('user.flat.name', 'Cyber Tower 404');

        $flatCode = $createRes->json('user.flat.flat_code');
        $flatId = $createRes->json('user.flat.id');
        $this->assertMatchesRegularExpression('/^FC-[A-Z0-9]{6}$/', $flatCode);

        // 2. Invalid flat_code fails validation
        $this->postJson('/api/register', [
            'mode' => 'join',
            'flat_code' => 'FC-INVALID',
            'name' => 'Bob Invalid',
            'email' => 'bob.invalid@flatcrew.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['flat_code']);

        // 3. Join Existing Flat -> creates a pending FlatJoinRequest without immediate token or flat_id
        $joinRes = $this->postJson('/api/register', [
            'mode' => 'join',
            'flat_code' => strtolower($flatCode),
            'name' => 'Bob Flatmate',
            'email' => 'bob@flatcrew.test',
            'room_no' => '405',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $joinRes->assertCreated()
            ->assertJsonPath('pending_approval', true)
            ->assertJsonPath('join_status', 'pending')
            ->assertJsonPath('token', null)
            ->assertJsonPath('user.flat_id', null)
            ->assertJsonPath('user.status', 'inactive')
            ->assertJsonPath('join_request.status', 'pending');

        $joinReqId = $joinRes->json('join_request.id');

        // Pending applicant cannot log in before manager approval
        $this->postJson('/api/login', [
            'email' => 'bob@flatcrew.test',
            'password' => 'secret123',
        ])->assertForbidden()
            ->assertJsonPath('join_status', 'pending');

        // 4. Flat manager reviews and approves Bob's join request
        $manager = User::where('email', 'alice@flatcrew.test')->first();
        Sanctum::actingAs($manager);

        $this->getJson('/api/join-requests')
            ->assertOk()
            ->assertJsonPath('pending_count', 1)
            ->assertJsonPath('join_requests.0.id', $joinReqId);

        $this->patchJson("/api/join-requests/{$joinReqId}/approve")
            ->assertOk()
            ->assertJsonPath('join_request.status', 'approved');

        // Approved user can now log in and access the flat
        $loginRes = $this->postJson('/api/login', [
            'email' => 'bob@flatcrew.test',
            'password' => 'secret123',
        ]);
        $loginRes->assertOk()
            ->assertJsonPath('user.role', 'member')
            ->assertJsonPath('user.flat_id', $flatId)
            ->assertJsonPath('user.flat.flat_code', $flatCode);

        // 5. Rejected join applicant remains blocked from flat access
        $rejectRes = $this->postJson('/api/register', [
            'mode' => 'join',
            'flat_code' => $flatCode,
            'name' => 'Eve Declined',
            'email' => 'eve@flatcrew.test',
            'room_no' => '406',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertCreated();

        Sanctum::actingAs($manager);
        $this->patchJson('/api/join-requests/' . $rejectRes->json('join_request.id') . '/reject')
            ->assertOk()
            ->assertJsonPath('join_request.status', 'rejected');

        $this->postJson('/api/login', [
            'email' => 'eve@flatcrew.test',
            'password' => 'secret123',
        ])->assertForbidden()
            ->assertJsonPath('join_status', 'rejected');
    }

    public function test_zero_cross_flat_data_leakage_across_all_endpoints(): void
    {
        $flatA = Flat::factory()->create(['name' => 'Flat Alpha']);
        $flatB = Flat::factory()->create(['name' => 'Flat Beta']);

        $managerA = User::factory()->create(['flat_id' => $flatA->id, 'role' => 'manager']);
        $memberA = User::factory()->create(['flat_id' => $flatA->id, 'role' => 'member']);
        $managerB = User::factory()->create(['flat_id' => $flatB->id, 'role' => 'manager']);
        $memberB = User::factory()->create(['flat_id' => $flatB->id, 'role' => 'member']);

        // Seed Flat B isolated data
        Sanctum::actingAs($managerB);
        $this->putJson('/api/bills', ['month_year' => '2026-12', 'electricity_bill' => 5000])->assertOk();
        $this->postJson('/api/deposits', ['user_id' => $memberB->id, 'amount' => 3000, 'date' => '2026-12-06'])->assertCreated();
        $this->postJson('/api/expenses', ['title' => 'Beta Secret Steak', 'category' => 'bazar', 'amount' => 999, 'date' => '2026-12-06'])->assertCreated();
        $msgB = Message::create(['flat_id' => $flatB->id, 'user_id' => $managerB->id, 'body' => 'Beta Private Notice', 'media_type' => 'text']);
        $mealB = Meal::create(['flat_id' => $flatB->id, 'user_id' => $memberB->id, 'date' => '2026-12-06', 'morning_meal' => true, 'noon_meal' => true, 'night_meal' => true]);
        $reqB = MealRequest::create(['flat_id' => $flatB->id, 'user_id' => $memberB->id, 'date' => '2026-12-06', 'meal_slot' => 'morning_meal', 'requested_state' => false, 'status' => 'pending']);
        $joinReqB = FlatJoinRequest::create(['flat_id' => $flatB->id, 'user_id' => $memberB->id, 'status' => 'pending']);

        // Act as Flat A manager -> must see ZERO Flat B records and be blocked on cross-flat mutations
        Sanctum::actingAs($managerA);

        $this->getJson('/api/members')->assertOk()->assertJsonCount(2, 'members');
        $this->getJson('/api/join-requests')->assertOk()->assertJsonCount(0, 'join_requests');
        $this->getJson('/api/deposits?month_year=2026-12')->assertOk()->assertJsonCount(0, 'deposits');
        $this->getJson('/api/expenses?month_year=2026-12')->assertOk()->assertJsonCount(0, 'expenses');
        $this->getJson('/api/bills?month_year=2026-12')->assertOk()->assertJsonPath('bills.electricity_bill', '0.00');
        $this->getJson('/api/finance/summary?month_year=2026-12')->assertOk()->assertJsonPath('overview.total_deposit', 0)->assertJsonCount(2, 'members');
        $this->getJson('/api/meals')->assertOk()->assertJsonCount(0, 'meals.data');
        $this->getJson('/api/messages')->assertOk()->assertJsonCount(0, 'messages.data');
        $this->getJson('/api/meal-requests')->assertOk()->assertJsonCount(0, 'meal_requests');

        // Cross-flat mutations strictly forbidden (403)
        $this->postJson('/api/deposits', ['user_id' => $memberB->id, 'amount' => 100, 'date' => '2026-12-06'])->assertForbidden();
        $this->putJson('/api/manager/transfer', ['new_manager_id' => $memberB->id])->assertForbidden();
        $this->deleteJson("/api/members/{$memberB->id}")->assertForbidden();
        $this->patchJson("/api/join-requests/{$joinReqB->id}/approve")->assertForbidden();
        $this->patchJson("/api/join-requests/{$joinReqB->id}/reject")->assertForbidden();
        $this->patchJson("/api/messages/{$msgB->id}/pin")->assertForbidden();
        $this->patchJson("/api/meal-requests/{$reqB->id}/approve")->assertForbidden();
        $this->patchJson("/api/meal-requests/{$reqB->id}/reject")->assertForbidden();
        $this->postJson('/api/meals/toggle', ['meal_type' => 'breakfast', 'target_user_id' => $memberB->id])->assertForbidden();
        $this->postJson('/api/meals', ['user_id' => $memberB->id, 'date' => '2026-12-02', 'morning_meal' => false, 'noon_meal' => true, 'night_meal' => true])->assertForbidden();
    }

    public function test_member_meal_request_and_manager_approve_reject_workflow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 11:00:00'));

        $flat = Flat::factory()->create();
        $manager = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager']);
        $member = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member']);

        // Member cannot mutate meals directly via POST /api/meals
        Sanctum::actingAs($member);
        $this->postJson('/api/meals', [
            'date' => '2026-12-06',
            'morning_meal' => false,
            'noon_meal' => true,
            'night_meal' => true,
        ])->assertForbidden();

        // Member clicks toggle from default OFF state -> creates pending ON requests (202)
        $reqOff = $this->postJson('/api/meals/toggle', [
            'meal_type' => 'breakfast',
            'date' => '2026-12-06',
        ]);
        $reqOff->assertStatus(202)
            ->assertJsonPath('meal_request.status', 'pending')
            ->assertJsonPath('meal_request.requested_state', true);
        $reqId1 = $reqOff->json('meal_request.id');

        $reqLunch = $this->postJson('/api/meals/toggle', [
            'meal_type' => 'lunch',
            'date' => '2026-12-06',
        ]);
        $reqLunch->assertStatus(202)
            ->assertJsonPath('meal_request.requested_state', true);
        $reqId2 = $reqLunch->json('meal_request.id');

        // Member cannot self-approve
        $this->patchJson("/api/meal-requests/{$reqId1}/approve")->assertForbidden();

        // Manager reviews pending queue -> approves #1, rejects #2
        Sanctum::actingAs($manager);
        $this->getJson('/api/meal-requests?status=pending')
            ->assertOk()
            ->assertJsonCount(2, 'meal_requests');

        $this->patchJson("/api/meal-requests/{$reqId1}/approve")
            ->assertOk()
            ->assertJsonPath('meal_request.status', 'approved')
            ->assertJsonPath('meal.morning_meal', true)
            ->assertJsonPath('meal.noon_meal', false)
            ->assertJsonPath('meal.night_meal', false);

        $this->patchJson("/api/meal-requests/{$reqId2}/reject")
            ->assertOk()
            ->assertJsonPath('meal_request.status', 'rejected');

        // Re-reviewing same request fails with 422
        $this->patchJson("/api/meal-requests/{$reqId1}/approve")->assertStatus(422);

        // Verify persisted meal row reflects only approved change (unapproved slots remain OFF/0)
        $this->assertDatabaseHas('meals', [
            'flat_id' => $flat->id,
            'user_id' => $member->id,
            'date' => '2026-12-06',
            'morning_meal' => 1,
            'noon_meal' => 0,
            'night_meal' => 0,
        ]);
    }
}

