<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Criteria 11 and 17: deleted records can be restored, and the audit trail can be exported. */
class ArchiveAndExportTest extends TestCase
{
    use RefreshDatabase;

    // The auth guard caches the user between requests inside one test, so reset it every time.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function login(array $attributes = []): array
    {
        $user = User::factory()->create($attributes);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('data.access_token');

        return [$user, ['Authorization' => "Bearer $token"]];
    }

    public function test_a_deleted_record_is_kept_and_the_librarian_can_restore_it(): void
    {
        [$librarian, $lib] = $this->login(['role' => 'librarian']);
        $record = Record::factory()->create(['user_id' => $librarian->id, 'status' => 'A']);

        $this->deleteJson("/api/v1/records/{$record->id}", [], $lib)->assertOk();

        $this->assertSoftDeleted('records', ['id' => $record->id]);
        $this->getJson("/api/v1/records/{$record->id}", $lib)->assertStatus(404);
        $this->getJson('/api/v1/records/trashed', $lib)->assertOk()->assertJsonPath('data.0.id', $record->id);

        $this->postJson("/api/v1/records/{$record->id}/restore", [], $lib)->assertOk();

        $this->assertNotSoftDeleted('records', ['id' => $record->id]);
        $this->getJson("/api/v1/records/{$record->id}", $lib)->assertOk();
    }

    public function test_students_cannot_see_or_restore_deleted_records(): void
    {
        [$librarian, $lib] = $this->login(['role' => 'librarian']);
        [, $student] = $this->login(['role' => 'user']);
        $record = Record::factory()->create(['user_id' => $librarian->id, 'status' => 'A']);
        $this->deleteJson("/api/v1/records/{$record->id}", [], $lib)->assertOk();

        $this->getJson('/api/v1/records/trashed', $student)->assertStatus(403);
        $this->postJson("/api/v1/records/{$record->id}/restore", [], $student)->assertStatus(403);
        $this->assertSoftDeleted('records', ['id' => $record->id]);
    }

    public function test_sign_in_events_are_in_the_session_group_and_not_in_the_audit_group(): void
    {
        [, $manager] = $this->login(['is_manager' => true]);
        $this->postJson('/api/v1/auth/register', ['name' => 'X', 'email' => 'not-an-email', 'password' => 'weak'])->assertStatus(422);

        $session = collect($this->getJson('/api/v1/activity-logs?group=session', $manager)->assertOk()->json('data'))->pluck('attributes.action');
        $audit = collect($this->getJson('/api/v1/activity-logs?group=audit', $manager)->assertOk()->json('data'))->pluck('attributes.action');

        $this->assertTrue($session->contains('login'));
        $this->assertTrue($session->contains('register_failed'));
        $this->assertFalse($audit->contains('register_failed'));
        $this->assertFalse($audit->contains('login'));
        $this->assertTrue($session->every(fn ($a) => in_array($a, ['login', 'logout', 'login_failed', 'register', 'register_failed', 'end_session'])));
    }

    public function test_the_manager_can_export_the_audit_trail_as_csv_and_others_cannot(): void
    {
        [, $manager] = $this->login(['is_manager' => true]);
        [, $student] = $this->login(['role' => 'user']);

        $response = $this->get('/api/v1/activity-logs/export', $manager + ['Accept' => 'text/csv'])
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Time,User,Action', $csv);
        $this->assertStringContainsString('login', $csv);

        $this->getJson('/api/v1/activity-logs/export', $student)->assertStatus(403);
    }
}
