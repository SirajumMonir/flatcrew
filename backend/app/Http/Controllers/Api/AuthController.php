<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flat;
use App\Models\MessSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Register a new operator: either create a new flat (manager) or join via flat_code (member)
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6|confirmed',
            'room_no' => 'nullable|string|max:50',
            'seat_rent' => 'nullable|numeric|min:0',
            'phone' => 'nullable|string|max:20',
            'mode' => 'nullable|in:create,join',
            'flat_name' => 'required_if:mode,create|nullable|string|max:100',
            'flat_code' => 'required_if:mode,join|nullable|string|max:20',
        ]);

        $mode = $validated['mode'] ?? (!empty($validated['flat_code']) ? 'join' : 'create');

        if ($mode === 'join') {
            $normalizedCode = strtoupper(trim((string) ($validated['flat_code'] ?? '')));
            $flat = Flat::where('flat_code', $normalizedCode)->first();

            if (!$flat) {
                throw ValidationException::withMessages([
                    'flat_code' => ['Invalid flat invite code. Please verify and try again.'],
                ]);
            }

            $user = User::create([
                'flat_id' => $flat->id,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'member',
                'room_no' => $validated['room_no'] ?? null,
                'seat_rent' => $validated['seat_rent'] ?? 0.00,
                'phone' => $validated['phone'] ?? null,
                'status' => 'active',
            ]);
        } else {
            $flatName = trim((string) ($validated['flat_name'] ?? ''));
            if ($flatName === '') {
                $flatName = 'FlatCrew ' . strtok($validated['name'], ' ');
            }

            $user = DB::transaction(function () use ($validated, $flatName) {
                $flat = Flat::create([
                    'name' => $flatName,
                    'flat_code' => Flat::generateUniqueCode(),
                ]);

                $creator = User::create([
                    'flat_id' => $flat->id,
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'manager',
                    'room_no' => $validated['room_no'] ?? null,
                    'seat_rent' => $validated['seat_rent'] ?? 0.00,
                    'phone' => $validated['phone'] ?? null,
                    'status' => 'active',
                ]);

                $flat->update(['created_by' => $creator->id]);

                MessSetting::create([
                    'flat_id' => $flat->id,
                    'flat_name' => $flat->name,
                    'mess_mode' => 'normal',
                    'cooking_type' => 'maid',
                    'has_breakfast' => true,
                    'breakfast_weight' => 1.00,
                    'min_monthly_meals' => 0,
                    'meal_cutoff_time' => '21:00:00',
                ]);

                return $creator;
            });
        }

        $token = $user->createToken('flatcrew_auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'User registered successfully',
            'user' => $user->load('flat:id,name,flat_code'),
            'token' => $token,
        ], 201);
    }

    // Login user and issue Sanctum token
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials provided.'],
            ]);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'status' => 'error',
                'message' => 'Your account is currently inactive. Contact your mess manager.',
            ], 403);
        }

        $token = $user->createToken('flatcrew_auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            'user' => $user->load('flat:id,name,flat_code'),
            'token' => $token,
        ]);
    }

    // Get authenticated user profile with flat metadata
    public function me(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'user' => $request->user()->load('flat:id,name,flat_code'),
        ]);
    }

    // Logout user (Revoke current token)
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out successfully',
        ]);
    }

    // List active flat members scoped strictly to current operator's flat_id
    public function members(Request $request)
    {
        $members = User::where('flat_id', $request->user()->flat_id)
            ->where('status', 'active')
            ->select('id', 'flat_id', 'name', 'room_no', 'role', 'status')
            ->orderByRaw("CASE WHEN role = 'manager' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'members' => $members,
        ]);
    }

    // Transfer manager role to another active member in the same flat (Manager only)
    public function transferManager(Request $request)
    {
        $currentManager = $request->user();

        if (!$currentManager || $currentManager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only the current manager can transfer this role.',
            ], 403);
        }

        $validated = $request->validate([
            'new_manager_id' => 'required|integer|exists:users,id',
        ]);

        $newManager = User::findOrFail($validated['new_manager_id']);

        if ((int) $newManager->flat_id !== (int) $currentManager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cross-flat manager transfer is forbidden.',
            ], 403);
        }

        if ($newManager->id === $currentManager->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'You are already the active manager.',
            ], 422);
        }

        if ($newManager->status !== 'active') {
            return response()->json([
                'status' => 'error',
                'message' => 'Manager role can only be transferred to an active flat member.',
            ], 422);
        }

        DB::transaction(function () use ($currentManager, $newManager): void {
            $currentManager->update(['role' => 'member']);
            $newManager->update(['role' => 'manager']);
        });

        return response()->json([
            'status' => 'success',
            'message' => "Manager role transferred to {$newManager->name}.",
            'user' => $currentManager->fresh()->load('flat:id,name,flat_code'),
            'new_manager' => $newManager->fresh()->only(['id', 'flat_id', 'name', 'room_no', 'role', 'status']),
        ]);
    }
}
