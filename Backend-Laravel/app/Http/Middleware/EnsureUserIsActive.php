<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Step 24: a deactivated account loses access at once, even with a token
 * that has not expired yet.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            return response()->json(['errors' => [[
                'type' => 'AccountDeactivated',
                'status' => 403,
                'message' => 'This account is deactivated. Please contact the librarian.',
            ]]], 403);
        }

        return $next($request);
    }
}
