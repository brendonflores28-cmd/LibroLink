<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Session management for the two ways to sign in (Laravel Sanctum):
 *
 *  - the React app uses a cookie session ("SPA authentication"). Its row is keyed "web:<hash of the session id>".
 *  - API clients (Postman, scripts, tests) use a personal access token. Its row is keyed "pat:<token id>".
 *
 * Each login gets one user_sessions row, so a session can be listed and ended from the sessions page,
 * and a session that was ended is refused on its next request.
 */
class SessionManager
{
    /** Identifier of a cookie session (the raw session id is never stored). */
    public static function webId(string $sessionId): string
    {
        return 'web:'.substr(hash('sha256', $sessionId), 0, 40);
    }

    public static function tokenKey(int|string $tokenId): string
    {
        return 'pat:'.$tokenId;
    }

    /** Start (or refresh) the row of a session that was just created. */
    public static function start(User $user, string $key, ?Carbon $expiresAt = null): UserSession
    {
        return UserSession::updateOrCreate(['token_id' => $key], [
            'user_id' => $user->id,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255),
            'last_seen_at' => now(),
            'expires_at' => $expiresAt,
        ]);
    }

    /** A refreshed token or session id keeps the same row. */
    public static function moveTo(?string $oldKey, User $user, string $newKey, ?Carbon $expiresAt = null): void
    {
        $session = $oldKey ? UserSession::where('token_id', $oldKey)->first() : null;

        if ($session) {
            $session->forceFill(['token_id' => $newKey, 'last_seen_at' => now(), 'expires_at' => $expiresAt])->save();

            return;
        }

        self::start($user, $newKey, $expiresAt);
    }

    /** Identifier of the session or token that signed the current request, if any. */
    public static function currentTokenId(): ?string
    {
        $request = request();
        $user = $request?->user();

        if (! $user) {
            return null;
        }

        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return self::tokenKey($token->getKey());
        }

        return $request->hasSession() ? self::webId($request->session()->getId()) : null;
    }

    /** When a cookie session stops being valid if it is not used (the session lifetime in config/session.php). */
    public static function webExpiry(): Carbon
    {
        return now()->addMinutes((int) config('session.lifetime'));
    }

    /** End every open session of a user (used when an account is deactivated). */
    public static function endAllFor(User $user, string $reason): int
    {
        return UserSession::where('user_id', $user->id)->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => $reason, 'updated_at' => now()]);
    }
}
