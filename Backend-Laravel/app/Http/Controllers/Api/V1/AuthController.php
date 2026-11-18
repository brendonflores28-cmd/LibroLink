<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginUserRequest;
use App\Http\Requests\Api\RegisterUserRequest;
use App\Models\User;
use App\Models\UserSession;
use App\Permissions\V1\Abilities;
use App\Services\ActivityLogger;
use App\Services\SessionManager;
use App\Traits\ApiResponses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @group Authentication
 *
 * Register, log in, refresh and log out (Laravel Sanctum).
 *
 * The React app signs in with a cookie session (SPA authentication: call GET /sanctum/csrf-cookie first,
 * then POST here). Other clients (Postman, scripts) get a personal access token and send it as a Bearer token.
 */
class AuthController extends Controller
{
    // Gives this controller the ok(), success() and error() response helpers
    use ApiResponses;

    /**
     * Register
     *
     * Creates the account and signs the user in immediately.
     *
     * @unauthenticated
     */
    public function register(RegisterUserRequest $request): JsonResponse
    {
        // Create the user. The password is hashed (bcrypt) before it is stored.
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $response = $this->signIn($request, $user, 'Registered successfully');
        ActivityLogger::log('register', $user, userId: $user->id);

        return $response;
    }

    /**
     * Log in
     *
     * From the React app (a stateful request) this starts a cookie session. From any other client it returns
     * an access token: send it as a Bearer token on every other request.
     *
     * @unauthenticated
     */
    public function login(LoginUserRequest $request): JsonResponse
    {
        $user = User::where('email', $request->input('email'))->first();

        // Same answer for an unknown email and a wrong password
        if (! $user || ! Hash::check((string) $request->input('password'), $user->password)) {
            ActivityLogger::log('login_failed', details: ['email' => (string) $request->input('email')]);

            return $this->error('Invalid credentials', 401);
        }

        if (! $user->is_active) {
            return $this->error('This account is deactivated. Please contact the librarian.', 403);
        }

        $response = $this->signIn($request, $user, 'Login successful');
        ActivityLogger::log('login', $user, userId: $user->id);

        return $response;
    }

    /** Cookie session for the SPA, personal access token for everything else. */
    private function signIn(Request $request, User $user, string $message): JsonResponse
    {
        $abilities = Abilities::getAbilities($user);

        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate(); // a new session id after login stops session fixation
            SessionManager::start($user, SessionManager::webId($request->session()->getId()), SessionManager::webExpiry());

            return $this->ok($message, ['token_type' => 'session', 'abilities' => $abilities]);
        }

        $minutes = (int) config('sanctum.expiration');
        $expires = $minutes > 0 ? now()->addMinutes($minutes) : null;
        $token = $user->createToken('api', $abilities, $expires);
        SessionManager::start($user, SessionManager::tokenKey($token->accessToken->getKey()), $expires);

        return $this->ok($message, [
            'access_token' => $token->plainTextToken,
            'token_type' => 'bearer',
            'expires_in' => $minutes * 60,
            'abilities' => $abilities,
        ]);
    }

    /** The signed-in user, with the abilities of their role (the React app reads them to show or hide buttons). */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return $this->ok('User retrieved', array_merge($user->toArray(), ['abilities' => Abilities::getAbilities($user)]));
    }

    /**
     * Refresh
     *
     * Gives a new token (API clients) or a new session id (the React app) and ends the old one.
     */
    public function refresh(Request $request): JsonResponse
    {
        $user = $request->user();
        $old = SessionManager::currentTokenId();
        $abilities = Abilities::getAbilities($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
            SessionManager::moveTo($old, $user, SessionManager::webId($request->session()->getId()), SessionManager::webExpiry());

            return $this->ok('Session refreshed', ['token_type' => 'session', 'abilities' => $abilities]);
        }

        $minutes = (int) config('sanctum.expiration');
        $expires = $minutes > 0 ? now()->addMinutes($minutes) : null;
        $token = $user->createToken('api', $abilities, $expires);
        $user->currentAccessToken()?->delete();
        SessionManager::moveTo($old, $user, SessionManager::tokenKey($token->accessToken->getKey()), $expires);

        return $this->ok('Token refreshed', [
            'access_token' => $token->plainTextToken,
            'token_type' => 'bearer',
            'expires_in' => $minutes * 60,
            'abilities' => $abilities,
        ]);
    }

    /**
     * Log out
     *
     * Ends the session. A token can never be used again; a cookie session is destroyed.
     */
    public function logout(Request $request): JsonResponse
    {
        UserSession::where('token_id', SessionManager::currentTokenId())->first()?->end('logout');
        ActivityLogger::log('logout');

        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $this->ok('Successfully logged out', null);
    }
}
