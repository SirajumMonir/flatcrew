<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Meal;
use App\Models\MealRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MealController extends Controller
{
    private const TYPE_MAP = [
        'breakfast' => 'morning_meal',
        'morning_meal' => 'morning_meal',
        'lunch' => 'noon_meal',
        'noon_meal' => 'noon_meal',
        'dinner' => 'night_meal',
        'night_meal' => 'night_meal',
    ];

    // Get meals list strictly scoped to current operator's flat_id
    public function index(Request $request)
    {
        $flatId = $request->user()->flat_id;

        $query = Meal::with('user:id,name,room_no')
            ->where('flat_id', $flatId);

        if ($request->filled('month_year')) {
            $query->where('date', 'like', $request->month_year . '%');
        }

        if ($request->filled('date')) {
            $query->where('date', Carbon::parse($request->date)->format('Y-m-d'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $perPage = max(1, min((int) $request->query('per_page', 30), 500));
        $meals = $query->orderBy('date', 'desc')->paginate($perPage);

        return response()->json([
            'status' => 'success',
            'meals' => $meals,
        ]);
    }

    // Toggle specific meal: Manager applies immediately (any date); Member submits a pending MealRequest
    public function toggle(Request $request)
    {
        $validated = $request->validate([
            'meal_type' => 'required|in:breakfast,lunch,dinner,morning_meal,noon_meal,night_meal',
            'date' => 'nullable|date',
            'target_user_id' => 'nullable|integer|exists:users,id',
        ]);

        $actor = $request->user();
        $flatId = $actor->flat_id;
        $mealDate = !empty($validated['date'])
            ? Carbon::parse($validated['date'])->format('Y-m-d')
            : Carbon::now()->toDateString();
        $column = self::TYPE_MAP[$validated['meal_type']];

        if ($actor->role !== 'manager') {
            $existingMeal = Meal::where('flat_id', $flatId)
                ->where('user_id', $actor->id)
                ->where('date', $mealDate)
                ->first();

            $currentState = $existingMeal ? (bool) $existingMeal->{$column} : false;
            $requestedState = !$currentState;

            $mealRequest = MealRequest::updateOrCreate(
                [
                    'flat_id' => $flatId,
                    'user_id' => $actor->id,
                    'date' => $mealDate,
                    'meal_slot' => $column,
                    'status' => 'pending',
                ],
                [
                    'requested_state' => $requestedState,
                ]
            );

            return response()->json([
                'status' => 'pending',
                'mode' => 'requested',
                'message' => 'Meal change request sent for Manager approval.',
                'meal_request' => $mealRequest->load('user:id,name,room_no'),
            ], 202);
        }

        // Manager direct toggle (supports current or back-dated entries for self or same-flat member)
        $targetUser = $actor;
        if (!empty($validated['target_user_id'])) {
            $targetUser = User::findOrFail($validated['target_user_id']);
            if ((int) $targetUser->flat_id !== (int) $flatId) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Forbidden. Target operator does not belong to your flat.',
                ], 403);
            }
        }

        $meal = DB::transaction(function () use ($flatId, $targetUser, $mealDate, $column, $actor) {
            $meal = Meal::firstOrCreate(
                [
                    'user_id' => $targetUser->id,
                    'date' => $mealDate,
                ],
                [
                    'flat_id' => $flatId,
                    'morning_meal' => 0,
                    'noon_meal' => 0,
                    'night_meal' => 0,
                    'is_locked' => false,
                ]
            );

            $newState = $meal->{$column} == 1 ? 0 : 1;
            $meal->update([$column => $newState]);

            MealRequest::where('flat_id', $flatId)
                ->where('user_id', $targetUser->id)
                ->where('date', $mealDate)
                ->where('meal_slot', $column)
                ->where('status', 'pending')
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                ]);

            return $meal->fresh();
        });

        return response()->json([
            'status' => 'success',
            'mode' => 'applied',
            'message' => 'Meal status toggled successfully',
            'meal' => $meal,
        ]);
    }

    // Direct set/update daily meals for any date (Manager only, scoped to same flat)
    public function storeOrUpdate(Request $request)
    {
        $actor = $request->user();
        if ($actor->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Members must submit meal change requests for Manager approval.',
            ], 403);
        }

        $validated = $request->validate([
            'date' => 'required|date',
            'user_id' => 'nullable|integer|exists:users,id',
            'morning_meal' => 'required|boolean',
            'noon_meal' => 'required|boolean',
            'night_meal' => 'required|boolean',
        ]);

        $mealDate = Carbon::parse($validated['date'])->format('Y-m-d');
        $targetUserId = $validated['user_id'] ?? $actor->id;
        $targetUser = User::findOrFail($targetUserId);
        if ((int) $targetUser->flat_id !== (int) $actor->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Target operator does not belong to your flat.',
            ], 403);
        }

        $meal = DB::transaction(function () use ($actor, $targetUser, $mealDate, $validated) {
            $meal = Meal::updateOrCreate(
                [
                    'user_id' => $targetUser->id,
                    'date' => $mealDate,
                ],
                [
                    'flat_id' => $actor->flat_id,
                    'morning_meal' => $validated['morning_meal'],
                    'noon_meal' => $validated['noon_meal'],
                    'night_meal' => $validated['night_meal'],
                    'is_locked' => false,
                ]
            );

            MealRequest::where('flat_id', $actor->flat_id)
                ->where('user_id', $targetUser->id)
                ->where('date', $mealDate)
                ->where('status', 'pending')
                ->update([
                    'status' => 'approved',
                    'reviewed_by' => $actor->id,
                    'reviewed_at' => now(),
                ]);

            return $meal->fresh()->load('user:id,name,room_no');
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Meal roster updated successfully',
            'meal' => $meal,
        ]);
    }

    // List meal requests (Managers see all flat requests; members see their own)
    public function requests(Request $request)
    {
        $user = $request->user();
        $status = $request->query('status', 'pending');

        $query = MealRequest::with(['user:id,name,room_no', 'reviewer:id,name'])
            ->where('flat_id', $user->flat_id);

        if ($user->role !== 'manager') {
            $query->where('user_id', $user->id);
        }

        if ($status !== 'all' && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        $requests = $query->orderBy('created_at', 'desc')->limit(50)->get();

        return response()->json([
            'status' => 'success',
            'meal_requests' => $requests,
        ]);
    }

    // Approve a pending meal request (Manager only, same flat)
    public function approveRequest(Request $request, MealRequest $mealRequest)
    {
        $manager = $request->user();
        if ($manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Manager clearance required.',
            ], 403);
        }

        if ((int) $mealRequest->flat_id !== (int) $manager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat request access denied.',
            ], 403);
        }

        if ($mealRequest->status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'This meal request has already been reviewed.',
            ], 422);
        }

        $requestDate = Carbon::parse($mealRequest->date)->format('Y-m-d');

        $meal = DB::transaction(function () use ($mealRequest, $manager, $requestDate) {
            $meal = Meal::firstOrCreate(
                [
                    'user_id' => $mealRequest->user_id,
                    'date' => $requestDate,
                ],
                [
                    'flat_id' => $mealRequest->flat_id,
                    'morning_meal' => 0,
                    'noon_meal' => 0,
                    'night_meal' => 0,
                    'is_locked' => false,
                ]
            );

            $meal->update([
                $mealRequest->meal_slot => $mealRequest->requested_state,
            ]);

            $mealRequest->update([
                'status' => 'approved',
                'reviewed_by' => $manager->id,
                'reviewed_at' => now(),
            ]);

            return $meal->fresh();
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Meal change request approved.',
            'meal_request' => $mealRequest->fresh()->load('user:id,name,room_no'),
            'meal' => $meal,
        ]);
    }

    // Reject a pending meal request (Manager only, same flat)
    public function rejectRequest(Request $request, MealRequest $mealRequest)
    {
        $manager = $request->user();
        if ($manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Manager clearance required.',
            ], 403);
        }

        if ((int) $mealRequest->flat_id !== (int) $manager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat request access denied.',
            ], 403);
        }

        if ($mealRequest->status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'This meal request has already been reviewed.',
            ], 422);
        }

        $mealRequest->update([
            'status' => 'rejected',
            'reviewed_by' => $manager->id,
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Meal change request rejected.',
            'meal_request' => $mealRequest->fresh()->load('user:id,name,room_no'),
        ]);
    }
}
