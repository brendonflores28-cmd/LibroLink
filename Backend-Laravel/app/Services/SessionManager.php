<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Session management. Every JWT carries a unique id ("jti"). Each login gets
 * one user_sessions row keyed by that id, so a session can be listed and
 * ended even though JWTs are stateless.
 */
class SessionManager
{
    /** Start a session for a token that was just issued. */
    public static function start(User $user, string $token): ?UserSession
    {
        [$jti, $exp] = self::claims($token);

        if (! $jti) {
            return null;
        }

        return UserSession::updateOrCreate(['token_id' => $jti], [
            'user_id' => $user->id,
            'ip_address' => request()?->ip(),
            'user_agent' => mb_substr((string) request()?->userAgent(), 0, 255),
            'last_seen_at' => now(),
            'expires_at' => $exp ? Carbon::createFromTimestamp($exp) : null,
        ]);
    }

    /** A refreshed token keeps the same session row. */
    public static function moveTo(?string $oldJti, User $user, string $newToken): void
    {
        [$jti, $exp] = self::claims($newToken);
        $session = $oldJti ? UserSession::where('token_id', $oldJti)->first() : null;

        if ($session && $jti) {
            $session->forceFill([
                'token_id' => $jti,
                'last_seen_at' => now(),
                'expires_at' => $exp ? Carbon::createFromTimestamp($exp) : null,
            ])->save();

            return;
        }

        self::start($user, $newToken);
    }

    /** The jti of the token on the current request, if any. */
    public static function currentTokenId(): ?string
    {
        try {
            return auth('api')->payload()->get('jti');
        } catch (Throwable) {
            return null;
        }
    }

    /** End every open session of a user (used when an account is deactivated). */
    public static function endAllFor(User $user, string $reason): int
    {
        return UserSession::where('user_id', $user->id)->whereNull('ended_at')
            ->update(['ended_at' => now(), 'end_reason' => $reason, 'updated_at' => now()]);
    }

    /** @return array{0: ?string, 1: ?int} */
    private static function claims(string $token): array
    {
        try {
            $payload = auth('api')->setToken($token)->payload();

            return [$payload->get('jti'), $payload->get('exp')];
        } catch (Throwable) {
            return [null, null];
        }
    }
}
