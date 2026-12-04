<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Meal;
use App\Models\MessSetting;
use Illuminate\Http\Request;
use Carbon\Carbon;

class MealController extends Controller
{
    // Get meals list (Filterable by date or user)
    public function index(Request $request)
    {
        $query = Meal::with('user:id,name,room_no');

        if ($request->has('date')) {
            $query->where('date', $request->date);
        }

        if ($request->has('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        // Members can view all meals, or default to current month
        $meals = $query->orderBy('date', 'desc')->paginate(30);

        return response()->json([
            'status' => 'success',
            'meals' => $meals,
        ]);
    }

    // Toggle or Set daily meals (Morning, Noon, Night)
    public function storeOrUpdate(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date',
            'morning_meal' => 'required|boolean',
            'noon_meal' => 'required|boolean',
            'night_meal' => 'required|boolean',
        ]);

        $userId = $request->user()->id;
        $mealDate = $validated['date'];

        // Check cutoff time restriction
        $settings = MessSetting::first();
        $cutoffTime = $settings ? $settings->meal_cutoff_time : '21:00:00';
        
        $today = Carbon::now()->toDateString();
        $nowTime = Carbon::now()->format('H:i:s');

        // If updating for today and current time has passed cutoff time, restrict it (unless manager)
        if ($mealDate === $today && $nowTime > $cutoffTime && $request->user()->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Meal update deadline (cutoff time: ' . $cutoffTime . ') has passed for today.',
            ], 400);
        }

        // Find or create meal record for the user on this date
        $meal = Meal::updateOrCreate(
            [
                'user_id' => $userId,
                'date' => $mealDate,
            ],
            [
                'morning_meal' => $validated['morning_meal'],
                'noon_meal' => $validated['noon_meal'],
                'night_meal' => $validated['night_meal'],
                'is_locked' => false,
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Meal preferences updated successfully',
            'meal' => $meal,
        ]);
    }
}