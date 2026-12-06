<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Register a new user (First user automatically becomes Manager)
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6|confirmed',
            'room_no' => 'nullable|string|max:50',
            'seat_rent' => 'nullable|numeric|min:0',
            'phone' => 'nullable|string|max:20',
        ]);

        // First registered user becomes 'manager', subsequent users default to 'member'
        $role = User::count() === 0 ? 'manager' : 'member';

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $role,
            'room_no' => $validated['room_no'] ?? null,
            'seat_rent' => $validated['seat_rent'] ?? 0.00,
            'phone' => $validated['phone'] ?? null,
            'status' => 'active',
        ]);

        $token = $user->createToken('flatcrew_auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'User registered successfully',
            'user' => $user,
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
            'user' => $user,
            'token' => $token,
        ]);
    }

    // Get authenticated user profile
    public function me(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'user' => $request->user(),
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

    // List active flat members for roster & manager transfer selection
    public function members(Request $request)
    {
        $members = User::where('status', 'active')
            ->select('id', 'name', 'room_no', 'role', 'status')
            ->orderByRaw("CASE WHEN role = 'manager' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'members' => $members,
        ]);
    }

    // Transfer manager role to another active flat member (Manager only)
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
            'user' => $currentManager->fresh(),
            'new_manager' => $newManager->fresh()->only(['id', 'name', 'room_no', 'role', 'status']),
        ]);
    }
}