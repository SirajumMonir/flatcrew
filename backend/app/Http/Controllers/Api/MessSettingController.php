<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MessSetting;
use Illuminate\Http\Request;

class MessSettingController extends Controller
{
    // Get current mess settings scoped strictly to user's flat_id
    public function index(Request $request)
    {
        $user = $request->user();
        $flatId = $user->flat_id;

        $settings = MessSetting::firstOrCreate(
            ['flat_id' => $flatId],
            [
                'flat_name' => $user->flat?->name ?? 'FlatCrew',
                'mess_mode' => 'normal',
                'cooking_type' => 'maid',
                'has_breakfast' => true,
                'breakfast_weight' => 1.00,
                'min_monthly_meals' => 0,
                'meal_cutoff_time' => '21:00:00',
            ]
        );

        return response()->json([
            'status' => 'success',
            'settings' => $settings,
        ]);
    }

    // Update mess settings for the user's flat (Manager only)
    public function update(Request $request)
    {
        $user = $request->user();
        if ($user->role !== 'manager') {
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

        $flatId = $user->flat_id;
        $settings = MessSetting::firstOrCreate(
            ['flat_id' => $flatId],
            [
                'flat_name' => $user->flat?->name ?? 'FlatCrew',
                'mess_mode' => 'normal',
                'cooking_type' => 'maid',
                'has_breakfast' => true,
                'breakfast_weight' => 1.00,
                'min_monthly_meals' => 0,
                'meal_cutoff_time' => '21:00:00',
            ]
        );

        $settings->update($validated);

        if (!empty($validated['flat_name']) && $user->flat) {
            $user->flat->update(['name' => $validated['flat_name']]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Mess settings updated successfully',
            'settings' => $settings->fresh(),
        ]);
    }
}
