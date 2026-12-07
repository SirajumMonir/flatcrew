<?php

namespace Tests\Feature;

use App\Models\Flat;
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

    public function test_custom_billing_cycle_date_range_and_optional_other_utility_bill(): void
    {
        $manager = User::factory()->create(['role' => 'manager', 'seat_rent' => 2000, 'status' => 'active']);
        $member = User::factory()->create(['role' => 'member', 'seat_rent' => 2000, 'status' => 'active']);

        // Meals & records spanning across Dec 2026 and Jan 2027
        Meal::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $member->id,
            'date' => '2026-12-10',
            'morning_meal' => false,
            'noon_meal' => true,
            'night_meal' => true,
        ]);
        Meal::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $member->id,
            'date' => '2027-01-12',
            'morning_meal' => false,
            'noon_meal' => true,
            'night_meal' => false,
        ]);
        // Outside custom range (should NOT be counted)
        Meal::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $member->id,
            'date' => '2026-12-01',
            'morning_meal' => true,
            'noon_meal' => true,
            'night_meal' => true,
        ]);

        Sanctum::actingAs($manager);

        $this->postJson('/api/deposits', [
            'user_id' => $member->id,
            'amount' => 1000,
            'date' => '2026-12-15',
        ])->assertCreated();
        $this->postJson('/api/deposits', [
            'user_id' => $member->id,
            'amount' => 500,
            'date' => '2027-01-10',
        ])->assertCreated();
        // Outside range deposit
        $this->postJson('/api/deposits', [
            'user_id' => $member->id,
            'amount' => 9999,
            'date' => '2026-12-03',
        ])->assertCreated();

        $this->postJson('/api/expenses', [
            'title' => 'Dec Bazar',
            'category' => 'bazar',
            'amount' => 300,
            'date' => '2026-12-20',
        ])->assertCreated();
        $this->postJson('/api/expenses', [
            'title' => 'Jan Bazar',
            'category' => 'bazar',
            'amount' => 300,
            'date' => '2027-01-15',
        ])->assertCreated();

        // Optional "other_fixed" permits null or empty without validation error
        $this->putJson('/api/bills', [
            'start_date' => '2026-12-06',
            'end_date' => '2027-01-16',
            'electricity_bill' => 1000,
            'gas_bill' => 500,
            'wifi_bill' => 500,
            'maid_bill' => 400,
            'other_fixed' => null,
            'other_note' => '',
        ])->assertOk()
            ->assertJsonPath('month_year', '2026-12-06..2027-01-16')
            ->assertJsonPath('start_date', '2026-12-06')
            ->assertJsonPath('end_date', '2027-01-16')
            ->assertJsonPath('bills.other_fixed', '0.00')
            ->assertJsonPath('bills.other_note', null);

        // Verify summary aggregates across the custom range [2026-12-06, 2027-01-16]
        $summary = $this->getJson('/api/finance/summary?start_date=2026-12-06&end_date=2027-01-16');
        $summary->assertOk()
            ->assertJsonPath('start_date', '2026-12-06')
            ->assertJsonPath('end_date', '2027-01-16')
            ->assertJsonPath('overview.total_deposit', 1500)
            ->assertJsonPath('overview.total_bazar_cost', 600)
            ->assertJsonPath('overview.remaining_meal_cash', 900)
            ->assertJsonPath('overview.total_fixed_utilities', 2400)
            ->assertJsonPath('overview.per_member_utility_share', 1200)
            ->assertJsonPath('overview.total_meals', 3)
            ->assertJsonPath('overview.meal_rate', 200);

        $this->getJson('/api/deposits?start_date=2026-12-06&end_date=2027-01-16')
            ->assertOk()
            ->assertJsonCount(2, 'deposits');

        $this->getJson('/api/expenses?start_date=2026-12-06&end_date=2027-01-16')
            ->assertOk()
            ->assertJsonCount(2, 'expenses');
    }

    public function test_manager_billing_cycle_syncs_to_members_and_seat_rents_update_settlement(): void
    {
        $flat = Flat::factory()->create();
        $otherFlat = Flat::factory()->create();

        $manager = User::factory()->create(['flat_id' => $flat->id, 'role' => 'manager', 'seat_rent' => 0, 'status' => 'active']);
        $member = User::factory()->create(['flat_id' => $flat->id, 'role' => 'member', 'seat_rent' => 0, 'status' => 'active']);
        $outsider = User::factory()->create(['flat_id' => $otherFlat->id, 'role' => 'member', 'seat_rent' => 0, 'status' => 'active']);

        Sanctum::actingAs($manager);

        // 1. Manager syncs flat billing cycle (Dec 6 -> Jan 16)
        $this->putJson('/api/finance/billing-cycle', [
            'start_date' => '2026-12-06',
            'end_date' => '2027-01-16',
        ])->assertOk()
            ->assertJsonPath('start_date', '2026-12-06')
            ->assertJsonPath('end_date', '2027-01-16');

        // 2. Manager updates individual seat rents for flat members (cross-flat rejected with 403)
        $this->putJson('/api/finance/seat-rents', [
            'rents' => [
                ['user_id' => $outsider->id, 'seat_rent' => 9999],
            ],
        ])->assertForbidden();

        $this->putJson('/api/finance/seat-rents', [
            'rents' => [
                ['user_id' => $manager->id, 'seat_rent' => 4200],
                ['user_id' => $member->id, 'seat_rent' => 3600],
            ],
        ])->assertOk();

        // 3. Member session automatically receives flat's active billing cycle & updated seat_rent without passing query dates
        Sanctum::actingAs($member->fresh());

        $this->putJson('/api/finance/billing-cycle', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ])->assertForbidden();

        $this->putJson('/api/finance/seat-rents', [
            'rents' => [['user_id' => $member->id, 'seat_rent' => 0]],
        ])->assertForbidden();

        $summary = $this->getJson('/api/finance/summary');
        $summary->assertOk()
            ->assertJsonPath('start_date', '2026-12-06')
            ->assertJsonPath('end_date', '2027-01-16')
            ->assertJsonPath('month_year', '2026-12-06..2027-01-16');

        $members = collect($summary->json('members'));
        $mgrRow = $members->firstWhere('user_id', $manager->id);
        $memRow = $members->firstWhere('user_id', $member->id);

        $this->assertEquals(4200.0, $mgrRow['seat_rent']);
        $this->assertEquals(4200.0, $mgrRow['utility_and_rent_due']);
        $this->assertEquals(3600.0, $memRow['seat_rent']);
        $this->assertEquals(3600.0, $memRow['utility_and_rent_due']);
    }
}

