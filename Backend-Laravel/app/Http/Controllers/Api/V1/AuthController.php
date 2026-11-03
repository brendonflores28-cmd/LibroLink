<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginUserRequest;
use App\Http\Requests\Api\RegisterUserRequest;
use App\Models\User;
use App\Models\UserSession;
use App\Services\ActivityLogger;
use App\Services\SessionManager;
use App\Traits\ApiResponses;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * @group Authentication
 *
 * Register, log in, refresh and log out.
 */
class AuthController extends Controller
{
    // Gives this controller the ok(), success() and error() response helpers
    use ApiResponses;

    /**
     * Register
     *
     * Creates the account and logs the user in immediately.
     *
     * @unauthenticated
     */
    public function register(RegisterUserRequest $request)
    {
        // Create the user. The password is hashed (bcrypt) before it is stored.
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        // Generate a JWT for the new user using the "api" guard
        $token = Auth::guard('api')->login($user);
        SessionManager::start($user, $token);
        ActivityLogger::log('register', $user, userId: $user->id);

        return $this->ok('Registered successfully', $this->formatToken($token));
    }

    /**
     * Log in
     *
     * Returns an access token. Send it as a Bearer token on every other request.
     *
     * @unauthenticated
     */
    public function login(LoginUserRequest $request)
    {
        $credentials = $request->only('email', 'password');

        // attempt() returns false when the email or password is wrong
        if (!$token = Auth::guard('api')->attempt($credentials)) {
            ActivityLogger::log('login_failed', details: ['email' => (string) $request->input('email')]);

            return $this->error('Invalid credentials', 401);
        }

        $user = Auth::guard('api')->setToken($token)->user();

        if (! $user->is_active) {
            Auth::guard('api')->logout();

            return $this->error('This account is deactivated. Please contact the librarian.', 403);
        }

        SessionManager::start($user, $token);
        ActivityLogger::log('login', $user, userId: $user->id);

        return $this->ok('Login successful', $this->formatToken($token));
    }

    // Verifying/reading an existing token: returns the user that owns the Bearer token
    public function me()
    {
        return $this->ok('User retrieved', Auth::guard('api')->user());
    }

    /**
     * This maps the raw token string to access_token, defines its authentication
     * standard as a bearer token, and dynamically calculates its lifespan (expires_in)
     * by fetching the API's configured Time-To-Live (TTL) in minutes and multiplying it
     * by 60 to convert it into seconds. This structured format complies with standard
     * OAuth 2.0 specifications, allowing frontend applications or mobile clients to
     * easily read the token, know how to attach it to future API request headers, and
     * track exactly when it will expire.
     */
    protected function formatToken(string $token): array
    {
        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => Auth::guard('api')->factory()->getTTL() * 60,
        ];
    }

    // Revoking Authentication Tokens (invalidating/blacklisting):
    // refresh() blacklists the current token and returns a brand-new one
    public function refresh()
    {
        $oldJti = SessionManager::currentTokenId();
        $token = Auth::guard('api')->refresh();
        SessionManager::moveTo($oldJti, Auth::guard('api')->setToken($token)->user(), $token);

        return $this->ok('Token refreshed', $this->formatToken($token));
    }

    // Logout: blacklists the current token so it can never be used again
    public function logout()
    {
        UserSession::where('token_id', SessionManager::currentTokenId())->first()?->end('logout');
        ActivityLogger::log('logout');
        Auth::guard('api')->logout();

        return $this->ok('Successfully logged out', null);
    }
}
