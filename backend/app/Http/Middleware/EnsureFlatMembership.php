<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFlatMembership
{
    /**
     * Ensure the authenticated user is actively attached to a flat tenant.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (!$user || !$user->flat_id || $user->status !== 'active') {
            return response()->json([
                'status' => 'error',
                'message' => 'Active flat tenant membership required.',
            ], 403);
        }

        return $next($request);
    }
}
