<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MessSetting;
use Illuminate\Http\Request;

class MessSettingController extends Controller
{
    // Get current mess settings
    public function index()
    {
        $settings = MessSetting::first();
        
        if (!$settings) {
            $settings = MessSetting::create([
                'flat_name' => 'FlatCrew',
                'mess_mode' => 'normal',
                'cooking_type' => 'maid',
                'has_breakfast' => true,
                'breakfast_weight' => 1.00,
                'min_monthly_meals' => 0,
                'meal_cutoff_time' => '21:00:00',
            ]);
        }

        return response()->json([
            'status' => 'success',
            'settings' => $settings,
        ]);
    }

    // Update mess settings (Manager only)
    public function update(Request $request)
    {
        // Check if user is manager
        if ($request->user()->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only mess manager can change settings.',
            ], 403);
        }

        $validated = $request->validate([
            'flat_name' => 'sometimes|string|max:255',
            'mess_mode' => 'sometimes|in:normal,ramadan',
            'cooking_type' => 'sometimes|in:maid,self',
            'has_breakfast' => 'sometimes|boolean',
            'breakfast_weight' => 'sometimes|numeric|min:0',
            'min_monthly_meals' => 'sometimes|integer|min:0',
            'meal_cutoff_time' => 'sometimes|date_format:H:i:s',
        ]);

        $settings = MessSetting::first();
        if (!$settings) {
            $settings = MessSetting::create($validated);
        } else {
            $settings->update($validated);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Mess settings updated successfully',
            'settings' => $settings,
        ]);
    }
}