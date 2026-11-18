<?php

namespace App\Http\Middleware;

use App\Models\UserSession;
use App\Services\SessionManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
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
        $key = $user ? SessionManager::currentTokenId() : null;

        if ($user && $key) {
            $session = UserSession::where('token_id', $key)->first();

            if ($session && ($session->ended_at !== null || ($session->expires_at && $session->expires_at->isPast()))) {
                if ($request->hasSession()) {
                    Auth::guard('web')->logout();
                    $request->session()->invalidate();
                }

                return response()->json(['errors' => [[
                    'type' => 'SessionEnded',
                    'status' => 401,
                    'message' => 'This session was ended. Please log in again.',
                ]]], 401);
            }

            if (! $session) {
                // A session or token that was created before session tracking existed.
                $token = $user->currentAccessToken();
                SessionManager::start($user, $key, $token instanceof PersonalAccessToken ? $token->expires_at : SessionManager::webExpiry());
            } elseif (! $session->last_seen_at || $session->last_seen_at->lt(now()->subMinute())) {
                $update = ['last_seen_at' => now()];

                if ($request->hasSession()) {
                    $update['expires_at'] = SessionManager::webExpiry(); // a cookie session expires after it was idle
                }

                $session->forceFill($update)->save();
            }
        }

        return $next($request);
    }
}
