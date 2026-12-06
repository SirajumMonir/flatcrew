<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Flat;
use App\Models\FlatJoinRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    // Register a new operator: create new flat (instant manager) or request to join via flat_code (pending manager approval)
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

            [$user, $joinRequest] = DB::transaction(function () use ($validated, $flat) {
                $applicant = User::create([
                    'flat_id' => null,
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'role' => 'member',
                    'room_no' => $validated['room_no'] ?? null,
                    'seat_rent' => $validated['seat_rent'] ?? 0.00,
                    'phone' => $validated['phone'] ?? null,
                    'status' => 'inactive',
                ]);

                $requestRecord = FlatJoinRequest::create([
                    'flat_id' => $flat->id,
                    'user_id' => $applicant->id,
                    'status' => 'pending',
                ]);

                return [$applicant, $requestRecord];
            });

            return response()->json([
                'status' => 'success',
                'pending_approval' => true,
                'join_status' => 'pending',
                'message' => "Join request submitted to {$flat->name}! Pending Manager Approval.",
                'flat' => $flat->only(['id', 'name', 'flat_code']),
                'user' => $user->only(['id', 'flat_id', 'name', 'email', 'role', 'room_no', 'status']),
                'join_request' => $joinRequest->load(['user:id,name,email,room_no', 'flat:id,name,flat_code']),
                'token' => null,
            ], 201);
        }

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

            return $creator;
        });

        $token = $user->createToken('flatcrew_auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'pending_approval' => false,
            'message' => 'User registered successfully',
            'user' => $user->load('flat:id,name,flat_code'),
            'token' => $token,
        ], 201);
    }

    // Login user and issue Sanctum token only for active flat members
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

        if (!$user->flat_id || $user->status !== 'active') {
            $latestRequest = FlatJoinRequest::with('flat:id,name,flat_code')
                ->where('user_id', $user->id)
                ->latest('id')
                ->first();

            if ($latestRequest && $latestRequest->status === 'pending') {
                return response()->json([
                    'status' => 'error',
                    'join_status' => 'pending',
                    'flat_name' => $latestRequest->flat?->name,
                    'message' => 'Pending Manager Approval. Your request to join this flat is awaiting manager review.',
                ], 403);
            }

            if ($latestRequest && $latestRequest->status === 'rejected') {
                return response()->json([
                    'status' => 'error',
                    'join_status' => 'rejected',
                    'message' => 'Access denied. Your flat join request was declined by the manager.',
                ], 403);
            }

            return response()->json([
                'status' => 'error',
                'join_status' => 'removed',
                'message' => 'Access denied. Your membership is inactive or was removed from the flat lobby.',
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
            ->select('id', 'flat_id', 'name', 'email', 'room_no', 'role', 'status')
            ->orderByRaw("CASE WHEN role = 'manager' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'members' => $members,
        ]);
    }

    // List join requests for the manager's flat lobby (Manager only)
    public function joinRequests(Request $request)
    {
        $manager = $request->user();
        if (!$manager || $manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Manager clearance required to inspect join requests.',
            ], 403);
        }

        $requests = FlatJoinRequest::with(['user:id,name,email,room_no', 'reviewer:id,name'])
            ->where('flat_id', $manager->flat_id)
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'status' => 'success',
            'pending_count' => $requests->where('status', 'pending')->count(),
            'join_requests' => $requests,
        ]);
    }

    // Approve a pending flat join request (Manager only)
    public function approveJoinRequest(Request $request, FlatJoinRequest $flatJoinRequest)
    {
        $manager = $request->user();
        if (!$manager || $manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only the flat manager can approve join requests.',
            ], 403);
        }

        if ((int) $flatJoinRequest->flat_id !== (int) $manager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat join approval denied.',
            ], 403);
        }

        if ($flatJoinRequest->status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only pending join requests can be approved.',
            ], 422);
        }

        $applicant = DB::transaction(function () use ($flatJoinRequest, $manager) {
            $user = User::findOrFail($flatJoinRequest->user_id);
            $user->update([
                'flat_id' => $manager->flat_id,
                'role' => 'member',
                'status' => 'active',
            ]);

            $flatJoinRequest->update([
                'status' => 'approved',
                'reviewed_by' => $manager->id,
                'reviewed_at' => now(),
            ]);

            return $user;
        });

        return response()->json([
            'status' => 'success',
            'message' => "{$applicant->name} approved and added to flat lobby.",
            'join_request' => $flatJoinRequest->fresh(['user:id,name,email,room_no', 'reviewer:id,name']),
        ]);
    }

    // Reject a pending flat join request (Manager only)
    public function rejectJoinRequest(Request $request, FlatJoinRequest $flatJoinRequest)
    {
        $manager = $request->user();
        if (!$manager || $manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only the flat manager can reject join requests.',
            ], 403);
        }

        if ((int) $flatJoinRequest->flat_id !== (int) $manager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cross-flat join rejection denied.',
            ], 403);
        }

        if ($flatJoinRequest->status !== 'pending') {
            return response()->json([
                'status' => 'error',
                'message' => 'Only pending join requests can be declined.',
            ], 422);
        }

        DB::transaction(function () use ($flatJoinRequest, $manager): void {
            $flatJoinRequest->update([
                'status' => 'rejected',
                'reviewed_by' => $manager->id,
                'reviewed_at' => now(),
            ]);

            if ($flatJoinRequest->user) {
                $flatJoinRequest->user->update([
                    'flat_id' => null,
                    'role' => 'member',
                    'status' => 'inactive',
                ]);
            }
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Join request declined.',
            'join_request' => $flatJoinRequest->fresh(['user:id,name,email,room_no', 'reviewer:id,name']),
        ]);
    }

    // Remove a member from the current flat lobby and revoke tokens immediately (Manager only)
    public function removeMember(Request $request, User $user)
    {
        $manager = $request->user();
        if (!$manager || $manager->role !== 'manager') {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Only the flat manager can remove flat members.',
            ], 403);
        }

        if ((int) $user->flat_id !== (int) $manager->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Forbidden. Cannot remove an operator outside your flat lobby.',
            ], 403);
        }

        if ((int) $user->id === (int) $manager->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Manager cannot remove themselves. Transfer command first.',
            ], 422);
        }

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->update([
                'flat_id' => null,
                'role' => 'member',
                'status' => 'inactive',
            ]);
        });

        return response()->json([
            'status' => 'success',
            'message' => "{$user->name} removed from flat lobby.",
            'removed_user_id' => $user->id,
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
