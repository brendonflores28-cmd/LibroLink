<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laravel Sanctum: a cookie session for the React app (SPA authentication) and personal access tokens for API clients.
 */
class SanctumAuthTest extends TestCase
{
    use RefreshDatabase;

    // The auth guard caches the user between requests inside one test, so reset it every time.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    /** Headers of a request that comes from the React app's own domain (a "stateful" request). */
    private function spa(): array
    {
        return ['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/', 'X-Requested-With' => 'XMLHttpRequest'];
    }

    public function test_the_react_app_gets_a_cookie_session_and_no_token(): void
    {
        $user = User::factory()->create(['role' => 'librarian']);

        $response = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], $this->spa())
            ->assertOk()
            ->assertJsonPath('data.token_type', 'session')
            ->assertJsonMissingPath('data.access_token');

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_contains($c->getName(), 'session'));
        $this->assertNotNull($cookie, 'the session cookie is set');
        $this->assertTrue($cookie->isHttpOnly(), 'JavaScript cannot read the session cookie');

        // The same cookie signs the next request, and the abilities come from the role
        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->getJson('/api/v1/auth/me', $this->spa())
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonFragment(['abilities' => \App\Permissions\V1\Abilities::getAbilities($user)]);
    }

    public function test_a_logged_out_cookie_session_is_refused(): void
    {
        $user = User::factory()->create();

        $login = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'], $this->spa());
        $cookie = collect($login->headers->getCookies())->first(fn ($c) => str_contains($c->getName(), 'session'));

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->postJson('/api/v1/auth/logout', [], $this->spa())
            ->assertOk();

        $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->getJson('/api/v1/auth/me', $this->spa())
            ->assertStatus(401);
    }

    public function test_api_clients_get_a_personal_access_token(): void
    {
        $user = User::factory()->create();

        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.token_type', 'bearer')
            ->json('data.access_token');

        $this->assertNotEmpty($token);

        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer $token"])
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        // logging out deletes the token: it can never be used again
        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer $token"])->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer $token"])->assertStatus(401);
    }

    public function test_a_wrong_password_and_an_unknown_email_get_the_same_answer(): void
    {
        $user = User::factory()->create();

        $wrong = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'not-the-password'])->assertStatus(401)->json();
        $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'not-the-password'])->assertStatus(401)->json();

        $this->assertSame($wrong, $unknown);
    }

    public function test_abilities_follow_the_role_for_both_ways_of_signing_in(): void
    {
        $student = User::factory()->create(['role' => 'user']);
        $librarian = User::factory()->create(['role' => 'librarian']);

        $this->assertFalse($student->tokenCan('record:update'));
        $this->assertTrue($librarian->tokenCan('record:update'));
    }

    public function test_a_csrf_token_mismatch_is_answered_with_419_not_500(): void
    {
        $response = app(\App\Exceptions\Handler::class)->render(request(), new \Illuminate\Session\TokenMismatchException);

        $this->assertSame(419, $response->getStatusCode());
    }

    public function test_a_browser_visit_to_the_api_without_signing_in_is_a_401_not_a_500(): void
    {
        $this->get('/api/v1/records', ['Accept' => 'text/html'])
            ->assertStatus(401)
            ->assertJsonPath('errors.0.status', 401);
    }
}
