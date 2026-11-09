<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    // The JWT guard caches the user between requests inside one test, so reset it every time.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();
        foreach (['tymon.jwt', 'tymon.jwt.auth', 'tymon.jwt.parser'] as $id) {
            $this->app->forgetInstance($id);
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function login(array $attributes = []): array
    {
        $user = User::factory()->create($attributes);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json('data.access_token');

        return [$user, ['Authorization' => "Bearer $token"]];
    }

    public function test_security_headers_are_sent(): void
    {
        $this->getJson('/api/v1/records')
            ->assertStatus(401)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'wrong-pass-1'])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'wrong-pass-1'])->assertStatus(429);
    }

    public function test_weak_passwords_are_rejected_on_register(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Weak', 'email' => 'weak@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertStatus(422)->assertJsonPath('errors.0.source', 'password');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Strong', 'email' => 'strong@example.com', 'password' => 'Str0ngPass', 'password_confirmation' => 'Str0ngPass',
        ])->assertOk();
    }

    public function test_students_cannot_list_users_or_see_emails(): void
    {
        [, $student] = $this->login();
        $author = User::factory()->create();
        Record::factory()->create(['user_id' => $author->id, 'status' => 'A']);

        $this->getJson('/api/v1/users', $student)->assertStatus(403);
        $this->getJson("/api/v1/users/{$author->id}", $student)->assertStatus(403);

        $row = $this->getJson('/api/v1/authors', $student)->assertOk()->json('data.0.attributes');
        $this->assertArrayNotHasKey('email', $row);
        $this->assertArrayNotHasKey('role', $row);
    }

    public function test_manager_sees_emails(): void
    {
        [, $manager] = $this->login(['is_manager' => true]);
        $row = $this->getJson('/api/v1/users', $manager)->assertOk()->json('data.0.attributes');
        $this->assertArrayHasKey('email', $row);
    }

    public function test_fake_pdf_is_rejected(): void
    {
        Storage::fake('local');
        [$librarian, $headers] = $this->login(['role' => 'librarian']);
        $record = Record::factory()->create(['user_id' => $librarian->id, 'status' => 'A']);
        $fake = UploadedFile::fake()->createWithContent('evil.pdf', '<?php echo 1;');

        $this->post("/api/v1/records/{$record->id}/file", ['file' => $fake], $headers + ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.source', 'file');
    }

    public function test_user_cannot_escalate_role_through_register(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'password' => 'Str0ngPass', 'password_confirmation' => 'Str0ngPass',
            'role' => 'librarian', 'is_manager' => true,
        ])->assertOk();

        $user = User::where('email', 'sneaky@example.com')->first();
        $this->assertSame('user', $user->role);
        $this->assertFalse($user->is_manager);
    }
}
