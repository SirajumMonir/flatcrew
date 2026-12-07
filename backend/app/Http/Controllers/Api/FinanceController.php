<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BazarExpense;
use App\Models\Deposit;
use App\Models\Flat;
use App\Models\Meal;
use App\Models\MonthlyBill;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FinanceController extends Controller
{
    private function hasFlatCycleColumns(): bool
    {
        return Schema::hasColumn('flats', 'billing_start_date')
            && Schema::hasColumn('flats', 'billing_end_date');
    }
    /**
     * Resolve billing cycle window from explicit start_date/end_date, month_year, or the flat's persisted active cycle.
     */
    private function resolveBillingCycle(Request $request): array
    {
        $request->validate([
            'month_year' => 'nullable|string|max:40',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $startInput = $request->input('start_date');
        $endInput = $request->input('end_date');
        $monthYearInput = trim((string) $request->input('month_year', ''));

        if ($startInput || $endInput) {
            $start = Carbon::parse($startInput ?: $endInput)->startOfDay();
            $end = Carbon::parse($endInput ?: $startInput)->startOfDay();
        } elseif ($monthYearInput !== '' && str_contains($monthYearInput, '..')) {
            [$rawStart, $rawEnd] = array_pad(explode('..', $monthYearInput, 2), 2, '');
            $start = Carbon::parse(trim($rawStart) ?: Carbon::now()->startOfMonth()->toDateString())->startOfDay();
            $end = Carbon::parse(trim($rawEnd) ?: $start->toDateString())->startOfDay();
        } elseif ($monthYearInput !== '' && preg_match('/^\d{4}-\d{2}$/', $monthYearInput)) {
            $start = Carbon::createFromFormat('Y-m', $monthYearInput)->startOfMonth();
            $end = $start->copy()->endOfMonth()->startOfDay();
        } else {
            $flat = $request->user()?->flat;
            if ($flat && $this->hasFlatCycleColumns() && $flat->billing_start_date && $flat->billing_end_date) {
                $start = Carbon::parse($flat->billing_start_date)->startOfDay();
                $end = Carbon::parse($flat->billing_end_date)->startOfDay();
            } else {
                $now = Carbon::now();
                $start = $now->copy()->startOfMonth();
                $end = $now->copy()->endOfMonth()->startOfDay();
            }
        }

        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        $startDate = $start->format('Y-m-d');
        $endDate = $end->format('Y-m-d');

        $isFullCalendarMonth = $start->copy()->startOfMonth()->format('Y-m-d') === $startDate
            && $start->copy()->endOfMonth()->format('Y-m-d') === $endDate;

        $cycleKey = $isFullCalendarMonth ? $start->format('Y-m') : "{$startDate}..{$endDate}";
        $cycleLabel = $isFullCalendarMonth ? $cycleKey : "{$startDate} → {$endDate}";

        return [
            'month_year' => $cycleKey,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'cycle_label' => $cycleLabel,
        ];
    }

    // Save & sync active billing cycle dates across all flat members (Manager only)
    public function updateBillingCycle(Request $request)
    {
        $manager = $request->user();
        if (!$manager || $manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only the flat manager can sync the billing cycle.',
            ], 403);
        }

        $validated = $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $startDate = Carbon::parse($validated['start_date'])->format('Y-m-d');
        $endDate = Carbon::parse($validated['end_date'])->format('Y-m-d');

        $flat = Flat::findOrFail($manager->flat_id);
        if ($this->hasFlatCycleColumns()) {
            $flat->update([
                'billing_start_date' => $startDate,
                'billing_end_date' => $endDate,
            ]);
        }

        $cycle = $this->resolveBillingCycle($request);
        $flatFields = $this->hasFlatCycleColumns()
            ? ['id', 'name', 'flat_code', 'billing_start_date', 'billing_end_date']
            : ['id', 'name', 'flat_code'];

        return response()->json([
            'status' => 'success',
            'message' => "Billing cycle synced across flat ({$cycle['cycle_label']}).",
            'month_year' => $cycle['month_year'],
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
            'cycle_label' => $cycle['cycle_label'],
            'flat' => $flat->fresh()->only($flatFields),
        ]);
    }

    // Batch-update monthly seat rents for active members inside current flat (Manager only)
    public function updateSeatRents(Request $request)
    {
        $manager = $request->user();
        if (!$manager || $manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only the flat manager can allocate seat rents.',
            ], 403);
        }

        $validated = $request->validate([
            'rents' => 'required|array|min:1',
            'rents.*.user_id' => 'required|integer|exists:users,id',
            'rents.*.seat_rent' => 'required|numeric|min:0',
        ]);

        $targetIds = collect($validated['rents'])->pluck('user_id')->unique()->all();
        $users = User::whereIn('id', $targetIds)->get()->keyBy('id');

        foreach ($targetIds as $targetId) {
            $targetUser = $users->get($targetId);
            if (!$targetUser || (int) $targetUser->flat_id !== (int) $manager->flat_id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden. Cannot assign seat rent to an operator outside your flat.',
                ], 403);
            }
        }

        DB::transaction(function () use ($validated, $users): void {
            foreach ($validated['rents'] as $entry) {
                $member = $users->get((int) $entry['user_id']);
                $member->update([
                    'seat_rent' => round((float) $entry['seat_rent'], 2),
                ]);
            }
        });

        $updatedMembers = User::where('flat_id', $manager->flat_id)
            ->where('status', 'active')
            ->select('id', 'flat_id', 'name', 'room_no', 'role', 'seat_rent')
            ->orderByRaw("CASE WHEN role = 'manager' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'message' => 'Member seat rents updated successfully.',
            'members' => $updatedMembers,
        ]);
    }

    // 1. Get all deposits for current flat (filterable by date range, month_year, or flat's active cycle)
    public function getDeposits(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $cycle = $this->resolveBillingCycle($request);

        $deposits = Deposit::with('user:id,name,room_no')
            ->where('flat_id', $flatId)
            ->whereDate('date', '>=', $cycle['start_date'])
            ->whereDate('date', '<=', $cycle['end_date'])
            ->orderBy('date', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'month_year' => $cycle['month_year'],
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
            'cycle_label' => $cycle['cycle_label'],
            'total_deposit' => (float) $deposits->sum('amount'),
            'deposits' => $deposits,
        ]);
    }

    // 2. Add a member deposit inside current flat (Manager only)
    public function storeDeposit(Request $request)
    {
        $manager = $request->user();
        if ($manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only mess manager can record deposits.',
            ], 403);
        }

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'nullable|string|max:50',
            'date' => 'required|date',
        ]);

        $targetUser = User::findOrFail($validated['user_id']);
        if ((int) $targetUser->flat_id !== (int) $manager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot record deposit for an operator outside your flat.',
            ], 403);
        }

        $deposit = Deposit::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $validated['user_id'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'] ?? 'Cash',
            'date' => Carbon::parse($validated['date'])->format('Y-m-d'),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Deposit recorded successfully',
            'deposit' => $deposit->load('user:id,name,room_no'),
        ], 201);
    }

    // 3. Get bazar & utility market expenses for current flat
    public function getExpenses(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $cycle = $this->resolveBillingCycle($request);

        $expenses = BazarExpense::with('user:id,name,room_no')
            ->where('flat_id', $flatId)
            ->whereDate('date', '>=', $cycle['start_date'])
            ->whereDate('date', '<=', $cycle['end_date'])
            ->orderBy('date', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'month_year' => $cycle['month_year'],
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
            'cycle_label' => $cycle['cycle_label'],
            'total_bazar' => (float) $expenses->where('category', 'bazar')->sum('amount'),
            'total_utility_market' => (float) $expenses->where('category', '!=', 'bazar')->sum('amount'),
            'expenses' => $expenses,
        ]);
    }

    // 4. Add a bazar expense inside current flat (Manager only)
    public function storeExpense(Request $request)
    {
        $manager = $request->user();
        if ($manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only mess manager can log expenses.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'amount' => 'required|numeric|min:1',
            'category' => 'required|in:bazar,utility_market,others',
            'date' => 'required|date',
            'receipt_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        $receiptPath = null;
        if ($request->hasFile('receipt_image')) {
            $receiptPath = $request->file('receipt_image')->store('receipts', 'public');
        }

        $expense = BazarExpense::create([
            'flat_id' => $manager->flat_id,
            'user_id' => $manager->id,
            'title' => $validated['title'],
            'amount' => $validated['amount'],
            'category' => $validated['category'],
            'receipt_image' => $receiptPath,
            'date' => Carbon::parse($validated['date'])->format('Y-m-d'),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Expense added successfully',
            'expense' => $expense->load('user:id,name,room_no'),
        ], 201);
    }

    // 5. Get or update monthly/cycle fixed bills for current flat
    public function getMonthlyBills(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $cycle = $this->resolveBillingCycle($request);

        $bills = MonthlyBill::firstOrCreate(
            [
                'flat_id' => $flatId,
                'month_year' => $cycle['month_year'],
            ],
            [
                'start_date' => $cycle['start_date'],
                'end_date' => $cycle['end_date'],
                'electricity_bill' => 0,
                'gas_bill' => 0,
                'wifi_bill' => 0,
                'maid_bill' => 0,
                'other_fixed' => 0,
                'other_note' => null,
            ]
        );

        if (!$bills->start_date || !$bills->end_date) {
            $bills->start_date = $cycle['start_date'];
            $bills->end_date = $cycle['end_date'];
            $bills->save();
        }

        return response()->json([
            'status' => 'success',
            'month_year' => $cycle['month_year'],
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
            'cycle_label' => $cycle['cycle_label'],
            'bills' => $bills,
        ]);
    }

    public function updateMonthlyBills(Request $request)
    {
        $manager = $request->user();
        if ($manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only mess manager can update fixed bills.',
            ], 403);
        }

        $validated = $request->validate([
            'month_year' => 'nullable|string|max:40',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'electricity_bill' => 'nullable|numeric|min:0',
            'gas_bill' => 'nullable|numeric|min:0',
            'wifi_bill' => 'nullable|numeric|min:0',
            'maid_bill' => 'nullable|numeric|min:0',
            'other_fixed' => 'nullable|numeric|min:0',
            'other_note' => 'nullable|string|max:120',
        ]);

        $cycle = $this->resolveBillingCycle($request);

        $attributes = [
            'flat_id' => $manager->flat_id,
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
        ];

        foreach (['electricity_bill', 'gas_bill', 'wifi_bill', 'maid_bill', 'other_fixed'] as $field) {
            if (array_key_exists($field, $validated)) {
                $attributes[$field] = $validated[$field] === null ? 0 : (float) $validated[$field];
            }
        }

        if (array_key_exists('other_note', $validated)) {
            $trimmedNote = trim((string) ($validated['other_note'] ?? ''));
            $attributes['other_note'] = $trimmedNote !== '' ? $trimmedNote : null;
        }

        $bills = DB::transaction(function () use ($manager, $cycle, $attributes, $request) {
            $bill = MonthlyBill::updateOrCreate(
                [
                    'flat_id' => $manager->flat_id,
                    'month_year' => $cycle['month_year'],
                ],
                $attributes
            );

            if ($this->hasFlatCycleColumns() && ($request->filled('start_date') || $request->filled('end_date'))) {
                Flat::where('id', $manager->flat_id)->update([
                    'billing_start_date' => $cycle['start_date'],
                    'billing_end_date' => $cycle['end_date'],
                ]);
            }

            return $bill->fresh();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Utility bills updated successfully',
            'month_year' => $cycle['month_year'],
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
            'cycle_label' => $cycle['cycle_label'],
            'bills' => $bills,
        ]);
    }

    // 6. Automated Finance Summary & Meal Rate Engine scoped to current flat & active billing cycle
    public function getMonthlySummary(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $cycle = $this->resolveBillingCycle($request);
        $breakfastWeight = 1.00;
        $hasBreakfast = true;

        $activeMembers = User::where('flat_id', $flatId)
            ->where('status', 'active')
            ->get();
        $memberCount = $activeMembers->count();

        $totalBazarCost = (float) BazarExpense::where('flat_id', $flatId)
            ->whereDate('date', '>=', $cycle['start_date'])
            ->whereDate('date', '<=', $cycle['end_date'])
            ->where('category', 'bazar')
            ->sum('amount');

        $sharedMarketCost = (float) BazarExpense::where('flat_id', $flatId)
            ->whereDate('date', '>=', $cycle['start_date'])
            ->whereDate('date', '<=', $cycle['end_date'])
            ->where('category', '!=', 'bazar')
            ->sum('amount');

        $bills = MonthlyBill::where('flat_id', $flatId)
            ->where('month_year', $cycle['month_year'])
            ->first();
        $totalFixedUtilities = $bills
            ? (float) ($bills->electricity_bill + $bills->gas_bill + $bills->wifi_bill + $bills->maid_bill + $bills->other_fixed)
            : 0.00;

        $totalUtilityPool = round($totalFixedUtilities + $sharedMarketCost, 2);
        $perMemberSharedUtility = $memberCount > 0
            ? round($totalUtilityPool / $memberCount, 2)
            : 0.00;

        $allMeals = Meal::where('flat_id', $flatId)
            ->whereDate('date', '>=', $cycle['start_date'])
            ->whereDate('date', '<=', $cycle['end_date'])
            ->get()
            ->groupBy('user_id');

        $totalMessMeals = 0.0;
        $memberMealsMap = [];

        foreach ($activeMembers as $member) {
            $userMeals = $allMeals->get($member->id, collect());
            $weightedCount = 0.0;

            foreach ($userMeals as $m) {
                if ($hasBreakfast && $m->morning_meal) {
                    $weightedCount += $breakfastWeight;
                }
                if ($m->noon_meal) {
                    $weightedCount += 1.0;
                }
                if ($m->night_meal) {
                    $weightedCount += 1.0;
                }
            }

            $memberMealsMap[$member->id] = $weightedCount;
            $totalMessMeals += $weightedCount;
        }

        // Meal Rate strictly uses Market/Bazar expenses / Total Flat Meals
        $mealRate = $totalMessMeals > 0 ? round($totalBazarCost / $totalMessMeals, 2) : 0.00;

        $depositsByUser = Deposit::where('flat_id', $flatId)
            ->whereDate('date', '>=', $cycle['start_date'])
            ->whereDate('date', '<=', $cycle['end_date'])
            ->selectRaw('user_id, SUM(amount) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $totalMessDeposit = 0.0;
        $memberSummary = [];

        foreach ($activeMembers as $member) {
            $deposit = (float) ($depositsByUser[$member->id] ?? 0.0);
            $totalMessDeposit += $deposit;

            $myMeals = $memberMealsMap[$member->id] ?? 0.0;
            $mealCost = round($myMeals * $mealRate, 2);
            $mealBalance = round($deposit - $mealCost, 2);
            $seatRent = (float) $member->seat_rent;
            $utilityAndRentDue = round($perMemberSharedUtility + $seatRent, 2);
            $netBalance = round($mealBalance - $utilityAndRentDue, 2);
            $totalPayable = round($mealCost + $utilityAndRentDue, 2);

            $memberSummary[] = [
                'user_id' => $member->id,
                'name' => $member->name,
                'room_no' => $member->room_no,
                'total_meals' => $myMeals,
                'meal_cost' => $mealCost,
                'total_deposit' => $deposit,
                'meal_balance' => $mealBalance,
                'meal_status' => $mealBalance >= 0 ? 'Receivable' : 'Due',
                'seat_rent' => $seatRent,
                'shared_utility' => $perMemberSharedUtility,
                'utility_and_rent_due' => $utilityAndRentDue,
                'total_cost' => $totalPayable,
                'balance' => $mealBalance,
                'net_balance' => $netBalance,
                'status' => $mealBalance >= 0 ? 'Receivable' : 'Due',
            ];
        }

        // Remaining Meal Cash strictly equals Total Deposits - Total Market/Bazar Expenses (isolated from Utility Bills)
        $remainingMealCash = round($totalMessDeposit - $totalBazarCost, 2);

        return response()->json([
            'status' => 'success',
            'month_year' => $cycle['month_year'],
            'start_date' => $cycle['start_date'],
            'end_date' => $cycle['end_date'],
            'cycle_label' => $cycle['cycle_label'],
            'overview' => [
                'total_deposit' => $totalMessDeposit,
                'total_bazar_cost' => $totalBazarCost,
                'remaining_meal_cash' => $remainingMealCash,
                'mess_cash_in_hand' => $remainingMealCash,
                'total_fixed_utilities' => $totalFixedUtilities,
                'shared_market_cost' => $sharedMarketCost,
                'total_utility_pool' => $totalUtilityPool,
                'per_member_utility_share' => $perMemberSharedUtility,
                'active_member_count' => $memberCount,
                'total_meals' => $totalMessMeals,
                'meal_rate' => $mealRate,
            ],
            'members' => $memberSummary,
        ]);
    }
}
