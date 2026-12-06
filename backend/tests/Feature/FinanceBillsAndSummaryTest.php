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

        // 4. Summary isolates Meal Deposit Pool from Fixed Utility Bills
        $summary = $this->getJson("/api/finance/summary?month_year={$month}");
        $summary->assertOk()
            ->assertJsonPath('overview.total_deposit', 4500)
            ->assertJsonPath('overview.total_bazar_cost', 200)
            ->assertJsonPath('overview.remaining_meal_cash', 4300)
            ->assertJsonPath('overview.mess_cash_in_hand', 4300)
            ->assertJsonPath('overview.total_fixed_utilities', 2250)
            ->assertJsonPath('overview.total_utility_pool', 2250)
            ->assertJsonPath('overview.per_member_utility_share', 1125)
            ->assertJsonPath('overview.total_meals', 2)
            ->assertJsonPath('overview.meal_rate', 100);

        $members = collect($summary->json('members'));
        $memberRow = $members->firstWhere('user_id', $member->id);
        $this->assertNotNull($memberRow);
        // Meal bucket: 4500 deposit - (2 * 100 = 200 meal_cost) = +4300 meal_balance
        $this->assertEquals(200.0, $memberRow['meal_cost']);
        $this->assertEquals(4300.0, $memberRow['meal_balance']);
        $this->assertEquals(4300.0, $memberRow['balance']);
        $this->assertEquals('Receivable', $memberRow['meal_status']);
        // Utility + Rent bucket: (2250 / 2 = 1125 shared_utility) + 2500 seat_rent = 3625 utility_and_rent_due
        $this->assertEquals(1125.0, $memberRow['shared_utility']);
        $this->assertEquals(3625.0, $memberRow['utility_and_rent_due']);
        $this->assertEquals(675.0, $memberRow['net_balance']);

        // 5. Increasing utility bills must NEVER alter meal_rate, remaining_meal_cash, or meal_balance
        $this->putJson('/api/bills', [
            'month_year' => $month,
            'electricity_bill' => 10000,
        ])->assertOk();

        $afterBills = $this->getJson("/api/finance/summary?month_year={$month}");
        $afterBills->assertOk()
            ->assertJsonPath('overview.remaining_meal_cash', 4300)
            ->assertJsonPath('overview.meal_rate', 100)
            ->assertJsonPath('overview.total_fixed_utilities', 11250)
            ->assertJsonPath('overview.per_member_utility_share', 5625);

        $afterMemberRow = collect($afterBills->json('members'))->firstWhere('user_id', $member->id);
        $this->assertEquals(4300.0, $afterMemberRow['meal_balance']);
        $this->assertEquals(5625.0, $afterMemberRow['shared_utility']);
        $this->assertEquals(8125.0, $afterMemberRow['utility_and_rent_due']);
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

