<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BazarExpense;
use App\Models\Deposit;
use App\Models\Meal;
use App\Models\MessSetting;
use App\Models\MonthlyBill;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    // 1. Get all deposits for current flat (filterable by month_year e.g. '2026-12')
    public function getDeposits(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));

        $deposits = Deposit::with('user:id,name,room_no')
            ->where('flat_id', $flatId)
            ->where('date', 'like', $monthYear . '%')
            ->orderBy('date', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'month_year' => $monthYear,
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
            'date' => $validated['date'],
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
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));

        $expenses = BazarExpense::with('user:id,name,room_no')
            ->where('flat_id', $flatId)
            ->where('date', 'like', $monthYear . '%')
            ->orderBy('date', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'month_year' => $monthYear,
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
            'date' => $validated['date'],
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Expense added successfully',
            'expense' => $expense->load('user:id,name,room_no'),
        ], 201);
    }

    // 5. Get or update monthly fixed bills for current flat
    public function getMonthlyBills(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));

        $bills = MonthlyBill::firstOrCreate(
            [
                'flat_id' => $flatId,
                'month_year' => $monthYear,
            ],
            [
                'electricity_bill' => 0,
                'gas_bill' => 0,
                'wifi_bill' => 0,
                'maid_bill' => 0,
                'other_fixed' => 0,
            ]
        );

        return response()->json([
            'status' => 'success',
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
            'month_year' => 'required|string|size:7', // e.g., '2026-12'
            'electricity_bill' => 'sometimes|numeric|min:0',
            'gas_bill' => 'sometimes|numeric|min:0',
            'wifi_bill' => 'sometimes|numeric|min:0',
            'maid_bill' => 'sometimes|numeric|min:0',
            'other_fixed' => 'sometimes|numeric|min:0',
        ]);

        $bills = MonthlyBill::updateOrCreate(
            [
                'flat_id' => $manager->flat_id,
                'month_year' => $validated['month_year'],
            ],
            array_merge($validated, ['flat_id' => $manager->flat_id])
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Monthly fixed bills updated successfully',
            'bills' => $bills,
        ]);
    }

    // 6. Automated Monthly Finance Summary & Meal Rate Engine scoped to current flat
    public function getMonthlySummary(Request $request)
    {
        $flatId = $request->user()->flat_id;
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));
        $settings = MessSetting::where('flat_id', $flatId)->first();
        $breakfastWeight = $settings ? (float) $settings->breakfast_weight : 1.00;
        $hasBreakfast = $settings ? (bool) $settings->has_breakfast : true;

        $activeMembers = User::where('flat_id', $flatId)
            ->where('status', 'active')
            ->get();
        $memberCount = $activeMembers->count();

        $totalBazarCost = (float) BazarExpense::where('flat_id', $flatId)
            ->where('date', 'like', $monthYear . '%')
            ->where('category', 'bazar')
            ->sum('amount');

        $sharedMarketCost = (float) BazarExpense::where('flat_id', $flatId)
            ->where('date', 'like', $monthYear . '%')
            ->where('category', '!=', 'bazar')
            ->sum('amount');

        $bills = MonthlyBill::where('flat_id', $flatId)
            ->where('month_year', $monthYear)
            ->first();
        $totalFixedUtilities = $bills
            ? (float) ($bills->electricity_bill + $bills->gas_bill + $bills->wifi_bill + $bills->maid_bill + $bills->other_fixed)
            : 0.00;

        $totalUtilityPool = round($totalFixedUtilities + $sharedMarketCost, 2);
        $perMemberSharedUtility = $memberCount > 0
            ? round($totalUtilityPool / $memberCount, 2)
            : 0.00;

        $allMeals = Meal::where('flat_id', $flatId)
            ->where('date', 'like', $monthYear . '%')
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
            ->where('date', 'like', $monthYear . '%')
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
            'month_year' => $monthYear,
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
