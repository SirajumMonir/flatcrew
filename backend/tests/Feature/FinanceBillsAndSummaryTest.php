<?php

namespace Tests\Feature;

use App\Models\Meal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinanceBillsAndSummaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_update_bills_record_member_deposit_log_expense_and_compute_summary(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'seat_rent' => 3000, 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'seat_rent' => 2500, 'status' => 'active']);
        $month = '2026-12';

        // Seed 2 meals for member (noon + night = 2 meals)
        Meal::create([
            'flat_id' => $member->flat_id,
            'user_id' => $member->id,
            'date' => '2026-12-06',
            'morning_meal' => false,
            'noon_meal' => true,
            'night_meal' => true,
        ]);

        Sanctum::actingAs($manager);

        // 1. Manager updates monthly fixed utility bills
        $this->putJson('/api/bills', [
            'month_year' => $month,
            'electricity_bill' => 1000,
            'gas_bill' => 500,
            'wifi_bill' => 500,
            'maid_bill' => 250,
            'other_fixed' => 0,
        ])->assertOk()
            ->assertJsonPath('bills.month_year', $month)
            ->assertJsonPath('bills.electricity_bill', '1000.00')
            ->assertJsonPath('bills.maid_bill', '250.00');

        // 2. Manager records deposit for another member
        $this->postJson('/api/deposits', [
            'user_id' => $member->id,
            'payment_method' => 'bKash',
            'amount' => 4500,
            'date' => '2026-12-06',
        ])->assertCreated()
            ->assertJsonPath('deposit.user_id', $member->id)
            ->assertJsonPath('deposit.payment_method', 'bKash');

        // 3. Manager logs bazar expense with title + category
        $this->postJson('/api/expenses', [
            'title' => 'Rice & Chicken',
            'category' => 'bazar',
            'amount' => 200,
            'date' => '2026-12-06',
        ])->assertCreated()
            ->assertJsonPath('expense.title', 'Rice & Chicken')
            ->assertJsonPath('expense.category', 'bazar');

        // 4. Summary returns overview & member settlement breakdown
        $summary = $this->getJson("/api/finance/summary?month_year={$month}");
        $summary->assertOk()
            ->assertJsonPath('overview.total_deposit', 4500)
            ->assertJsonPath('overview.total_bazar_cost', 200)
            ->assertJsonPath('overview.total_fixed_utilities', 2250)
            ->assertJsonPath('overview.total_meals', 2)
            ->assertJsonPath('overview.meal_rate', 100);

        $members = collect($summary->json('members'));
        $memberRow = $members->firstWhere('user_id', $member->id);
        $this->assertNotNull($memberRow);
        // 2 meals * 100 = 200 meal_cost; 2250 / 2 members = 1125 shared_utility; 2500 seat_rent => 3825 total_cost; 4500 - 3825 = +675
        $this->assertEquals(200.0, $memberRow['meal_cost']);
        $this->assertEquals(1125.0, $memberRow['shared_utility']);
        $this->assertEquals(3825.0, $memberRow['total_cost']);
        $this->assertEquals(675.0, $memberRow['balance']);
        $this->assertEquals('Receivable', $memberRow['status']);
    }

    public function test_member_can_view_bills_and_summary_but_cannot_mutate_bills(): void
    {
        $member = User::factory()->create(['role' => 'member', 'status' => 'active']);
        Sanctum::actingAs($member);

        $this->getJson('/api/bills?month_year=2026-12')->assertOk();
        $this->getJson('/api/finance/summary?month_year=2026-12')->assertOk();
        $this->putJson('/api/bills', [
            'month_year' => '2026-12',
            'electricity_bill' => 999,
        ])->assertForbidden();
    }
}

