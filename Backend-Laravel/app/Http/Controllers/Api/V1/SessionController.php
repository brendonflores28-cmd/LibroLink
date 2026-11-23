<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\UserSessionResource;
use App\Models\UserSession;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Sessions
 *
 * Session management. Everyone sees and ends their own sessions; the
 * librarian sees and ends anyone's.
 */
class SessionController extends APIController
{
    /**
     * List sessions
     *
     * @queryParam active boolean Only sessions still signed in. Example: 1
     * @queryParam status string active or ended. Example: ended
     * @queryParam user integer Librarian only: one user's sessions. Example: 3
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $me = $request->user();
        $query = UserSession::with('user')->latest('last_seen_at');

        if ($me->tokenCan(Abilities::ManageSessions)) {
            if ($request->filled('user')) {
                $query->where('user_id', (int) $request->query('user'));
            }
        } else {
            $query->where('user_id', $me->id);
        }

        if ($request->boolean('active') || $request->query('status') === 'active') {
            $query->active();
        } elseif ($request->query('status') === 'ended') {
            $query->whereNotIn('id', UserSession::active()->select('id'));
        }

        return UserSessionResource::collection($query->paginate($this->perPage())->withQueryString());
    }

    /**
     * End a session
     *
     * Signs that device out at once.
     *
     * @urlParam session integer required Example: 4
     */
    public function destroy(Request $request, UserSession $session): JsonResponse
    {
        $me = $request->user();

        if ((int) $session->user_id !== (int) $me->id && ! $me->tokenCan(Abilities::ManageSessions)) {
            return $this->notAuthorized();
        }

        $session->end('revoked');
        ActivityLogger::log('end_session', $session->user, ['sessionId' => $session->id]);

        return $this->ok('Session ended');
    }

    /**
     * End my other sessions
     *
     * Signs out every other device of the current user.
     */
    public function destroyOthers(Request $request): JsonResponse
    {
        $current = \App\Services\SessionManager::currentTokenId();
        $count = UserSession::where('user_id', $request->user()->id)
            ->whereNull('ended_at')
            ->when($current, fn ($q) => $q->where('token_id', '!=', $current))
            ->update(['ended_at' => now(), 'end_reason' => 'revoked', 'updated_at' => now()]);

        ActivityLogger::log('end_other_sessions', $request->user(), ['count' => $count]);

        return $this->ok("Signed out of {$count} other session(s)", ['ended' => $count]);
    }
}
