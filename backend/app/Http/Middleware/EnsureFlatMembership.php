<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFlatMembership
{
    /**
     * Ensure the authenticated user is attached to a flat tenant.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || !$request->user()->flat_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Flat tenant membership required.',
            ], 403);
        }

        return $next($request);
    }
}

