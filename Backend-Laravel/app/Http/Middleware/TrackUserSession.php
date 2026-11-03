<?php

namespace App\Http\Middleware;

use App\Models\UserSession;
use App\Services\SessionManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session management: a token whose session was ended (logout, ended by the
 * librarian, account deactivated) is refused, even before it expires.
 * Also records when the session was last used.
 */
class TrackUserSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $jti = $user ? SessionManager::currentTokenId() : null;

        if ($user && $jti) {
            $session = UserSession::where('token_id', $jti)->first();

            if ($session && $session->ended_at !== null) {
                return response()->json(['errors' => [[
                    'type' => 'SessionEnded',
                    'status' => 401,
                    'message' => 'This session was ended. Please log in again.',
                ]]], 401);
            }

            if (! $session) {
                // A token issued before session tracking existed.
                SessionManager::start($user, (string) auth('api')->getToken());
            } elseif (! $session->last_seen_at || $session->last_seen_at->lt(now()->subMinute())) {
                $session->forceFill(['last_seen_at' => now()])->save();
            }
        }

        return $next($request);
    }
}
