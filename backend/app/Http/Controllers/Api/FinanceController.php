<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BazarExpense;
use App\Models\Deposit;
use App\Models\Meal;
use App\Models\MessSetting;
use App\Models\MonthlyBill;
use App\Models\User;
use Illuminate\Http\Request;
use Carbon\Carbon;

class FinanceController extends Controller
{
    // 1. Get all deposits (filterable by month_year e.g. '2026-12')
    public function getDeposits(Request $request)
    {
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));
        $deposits = Deposit::with('user:id,name,room_no')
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

    // 2. Add a member deposit (Manager only)
    public function storeDeposit(Request $request)
    {
        if ($request->user()->role !== 'manager') {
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

        $deposit = Deposit::create([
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

    // 3. Get bazar & utility market expenses
    public function getExpenses(Request $request)
    {
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));
        $expenses = BazarExpense::with('user:id,name,room_no')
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

    // 4. Add a bazar expense (Manager only, with optional receipt image upload)
    public function storeExpense(Request $request)
    {
        if ($request->user()->role !== 'manager') {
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
            'user_id' => $request->user()->id,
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

    // 5. Get or update monthly fixed bills (Manager only for update)
    public function getMonthlyBills(Request $request)
    {
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));
        $bills = MonthlyBill::firstOrCreate(
            ['month_year' => $monthYear],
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
        if ($request->user()->role !== 'manager') {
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
            ['month_year' => $validated['month_year']],
            $validated
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Monthly fixed bills updated successfully',
            'bills' => $bills,
        ]);
    }

    // 6. Automated Monthly Finance Summary & Meal Rate Calculation Engine
    public function getMonthlySummary(Request $request)
    {
        $monthYear = $request->query('month_year', Carbon::now()->format('Y-m'));
        $settings = MessSetting::first();
        $breakfastWeight = $settings ? (float) $settings->breakfast_weight : 1.00;
        $hasBreakfast = $settings ? (bool) $settings->has_breakfast : true;

        $activeMembers = User::where('status', 'active')->get();
        $memberCount = $activeMembers->count();

        // Total Bazar Cost (Only 'bazar' category counts toward Meal Rate)
        $totalBazarCost = (float) BazarExpense::where('date', 'like', $monthYear . '%')
            ->where('category', 'bazar')
            ->sum('amount');

        // Shared Non-Bazar Expenses ('utility_market' + 'others')
        $sharedMarketCost = (float) BazarExpense::where('date', 'like', $monthYear . '%')
            ->where('category', '!=', 'bazar')
            ->sum('amount');

        // Fixed Utility Bills
        $bills = MonthlyBill::where('month_year', $monthYear)->first();
        $totalFixedUtilities = $bills
            ? (float) ($bills->electricity_bill + $bills->gas_bill + $bills->wifi_bill + $bills->maid_bill + $bills->other_fixed)
            : 0.00;

        $perMemberSharedUtility = $memberCount > 0
            ? round(($totalFixedUtilities + $sharedMarketCost) / $memberCount, 2)
            : 0.00;

        // Calculate Weighted Meals per member & overall
        $allMeals = Meal::where('date', 'like', $monthYear . '%')->get();
        $totalMessMeals = 0.0;
        $memberMealsMap = [];

        foreach ($activeMembers as $member) {
            $userMeals = $allMeals->where('user_id', $member->id);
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

        // Dynamic Meal Rate
        $mealRate = $totalMessMeals > 0 ? round($totalBazarCost / $totalMessMeals, 2) : 0.00;

        // Build Member-wise Financial Ledger
        $totalMessDeposit = 0.0;
        $memberSummary = [];

        foreach ($activeMembers as $member) {
            $deposit = (float) Deposit::where('user_id', $member->id)
                ->where('date', 'like', $monthYear . '%')
                ->sum('amount');

            $totalMessDeposit += $deposit;
            $myMeals = $memberMealsMap[$member->id] ?? 0.0;
            $mealCost = round($myMeals * $mealRate, 2);
            $seatRent = (float) $member->seat_rent;
            $totalPayable = round($mealCost + $perMemberSharedUtility + $seatRent, 2);
            $balance = round($deposit - $totalPayable, 2); // Positive = Refundable, Negative = Due

            $memberSummary[] = [
                'user_id' => $member->id,
                'name' => $member->name,
                'room_no' => $member->room_no,
                'total_meals' => $myMeals,
                'meal_cost' => $mealCost,
                'seat_rent' => $seatRent,
                'shared_utility' => $perMemberSharedUtility,
                'total_cost' => $totalPayable,
                'total_deposit' => $deposit,
                'balance' => $balance,
                'status' => $balance >= 0 ? 'Receivable' : 'Due',
            ];
        }

        return response()->json([
            'status' => 'success',
            'month_year' => $monthYear,
            'overview' => [
                'total_deposit' => $totalMessDeposit,
                'total_bazar_cost' => $totalBazarCost,
                'total_fixed_utilities' => $totalFixedUtilities,
                'shared_market_cost' => $sharedMarketCost,
                'total_meals' => $totalMessMeals,
                'meal_rate' => $mealRate,
                'mess_cash_in_hand' => round($totalMessDeposit - ($totalBazarCost + $sharedMarketCost + $totalFixedUtilities), 2),
            ],
            'members' => $memberSummary,
        ]);
    }
}