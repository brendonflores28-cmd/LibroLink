<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Settings: read global + own preferences, change global (staff), save own (anyone),
 * and the download endpoint gated by the global allowDownload flag.
 * Covers the student, faculty, librarian and manager roles.
 */
class SettingsTest extends TestCase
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

    /** A record that owns a full-copy PDF stored on the (faked) local disk. */
    private function withPdf(User $owner, string $status = 'A'): Record
    {
        Storage::fake('local');
        Storage::disk('local')->put('records/test.pdf', '%PDF-1.4 test');

        return Record::factory()->create([
            'user_id' => $owner->id,
            'status' => $status,
            'file_path' => 'records/test.pdf',
        ]);
    }

    public function test_the_manager_sets_the_daily_question_limit_for_everyone(): void
    {
        [, $manager] = $this->login(['is_manager' => true]);
        [$student, $studentHeaders] = $this->login();
        [, $librarian] = $this->login(['role' => 'librarian']);

        // the default is 50, shown only to the manager
        $this->assertSame(50, $student->questionLimit());
        $this->getJson('/api/v1/settings', $manager)->assertJsonPath('data.global.dailyQuestionLimit', 50);
        $this->getJson('/api/v1/settings', $studentHeaders)->assertJsonMissingPath('data.global.dailyQuestionLimit');

        $this->putJson('/api/v1/settings/global', ['dailyQuestionLimit' => 75], $manager)
            ->assertOk()
            ->assertJsonPath('data.global.dailyQuestionLimit', 75);
        $this->assertSame(75, $student->fresh()->questionLimit());

        // a limit set on one user wins over the global one
        $student->forceFill(['daily_question_limit' => 5])->save();
        $this->assertSame(5, $student->fresh()->questionLimit());

        // only the manager may change it, and the value must be 1 to 1000
        $this->putJson('/api/v1/settings/global', ['dailyQuestionLimit' => 10], $librarian)->assertStatus(403);
        $this->putJson('/api/v1/settings/global', ['dailyQuestionLimit' => 0], $manager)->assertStatus(422);
        $this->putJson('/api/v1/settings/global', ['dailyQuestionLimit' => 5000], $manager)->assertStatus(422);
    }

    public function test_every_role_can_read_their_settings(): void
    {
        foreach ([[], ['role' => 'faculty'], ['role' => 'librarian'], ['is_manager' => true]] as $attributes) {
            [, $headers] = $this->login($attributes);

            $this->getJson('/api/v1/settings', $headers)
                ->assertOk()
                ->assertJsonStructure(['data' => ['global' => ['allowDownload'], 'mine']])
                ->assertJsonPath('data.global.allowDownload', true);
        }
    }

    public function test_only_librarian_and_manager_can_update_global_settings(): void
    {
        [, $student] = $this->login();
        [, $faculty] = $this->login(['role' => 'faculty']);
        [, $librarian] = $this->login(['role' => 'librarian']);
        [, $manager] = $this->login(['is_manager' => true]);

        $this->putJson('/api/v1/settings/global', ['allowDownload' => false], $student)->assertStatus(403);
        $this->putJson('/api/v1/settings/global', ['allowDownload' => false], $faculty)->assertStatus(403);

        $this->putJson('/api/v1/settings/global', ['allowDownload' => false], $librarian)
            ->assertOk()
            ->assertJsonPath('data.global.allowDownload', false);

        $this->putJson('/api/v1/settings/global', ['allowDownload' => true], $manager)
            ->assertOk()
            ->assertJsonPath('data.global.allowDownload', true);
    }

    public function test_global_settings_request_requires_a_boolean_allow_download(): void
    {
        [, $librarian] = $this->login(['role' => 'librarian']);

        $this->putJson('/api/v1/settings/global', [], $librarian)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.source', 'allowDownload');

        $this->putJson('/api/v1/settings/global', ['allowDownload' => 'yes'], $librarian)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.source', 'allowDownload');
    }

    public function test_any_user_can_save_their_own_preferences(): void
    {
        foreach ([[], ['role' => 'faculty'], ['role' => 'librarian'], ['is_manager' => true]] as $attributes) {
            [, $headers] = $this->login($attributes);

            $this->putJson('/api/v1/settings/me', ['theme' => 'dark', 'recordsPerPage' => 25], $headers)
                ->assertOk()
                ->assertJsonPath('data.mine.theme', 'dark')
                ->assertJsonPath('data.mine.recordsPerPage', 25);

            $this->getJson('/api/v1/settings', $headers)
                ->assertOk()
                ->assertJsonPath('data.mine.theme', 'dark')
                ->assertJsonPath('data.mine.recordsPerPage', 25);
        }
    }

    public function test_put_replaces_the_whole_preferences_object(): void
    {
        [, $headers] = $this->login();

        $this->putJson('/api/v1/settings/me', ['theme' => 'dark', 'lang' => 'en'], $headers)->assertOk();
        $this->putJson('/api/v1/settings/me', ['theme' => 'light'], $headers)->assertOk();

        $this->assertSame(['theme' => 'light'], $this->getJson('/api/v1/settings', $headers)->json('data.mine'));
    }

    public function test_preferences_validation_rejects_non_scalar_values_and_bad_keys(): void
    {
        [, $headers] = $this->login();

        $this->putJson('/api/v1/settings/me', ['bad' => ['nested' => true]], $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.source', 'preferences');

        $this->putJson('/api/v1/settings/me', ['1bad' => 'x'], $headers)
            ->assertStatus(422)
            ->assertJsonPath('errors.0.source', 'preferences');
    }

    public function test_download_works_when_enabled_and_blocked_when_disabled(): void
    {
        [, $student] = $this->login();
        [$author, $authorHeaders] = $this->login(['role' => 'faculty']);
        [, $librarian] = $this->login(['role' => 'librarian']);
        $record = $this->withPdf($author); // published, full copy

        // Downloads are on by default, and a reader may open the full copy.
        $this->get("/api/v1/records/{$record->id}/download", $student + ['Accept' => 'application/json'])
            ->assertOk();

        // A librarian turns downloads off -> everyone is blocked.
        $this->putJson('/api/v1/settings/global', ['allowDownload' => false], $librarian)->assertOk();

        $this->get("/api/v1/records/{$record->id}/download", $student + ['Accept' => 'application/json'])
            ->assertStatus(403);
        $this->get("/api/v1/records/{$record->id}/download", $authorHeaders + ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_download_respects_the_on_hold_check(): void
    {
        [$author, $authorHeaders] = $this->login(['role' => 'faculty']);
        [, $student] = $this->login();
        $record = $this->withPdf($author, 'H'); // held full copy

        // Another user cannot download a held full copy.
        $this->get("/api/v1/records/{$record->id}/download", $student + ['Accept' => 'application/json'])
            ->assertStatus(403);

        // The author still can while downloads are on.
        $this->get("/api/v1/records/{$record->id}/download", $authorHeaders + ['Accept' => 'application/json'])
            ->assertOk();
    }

    public function test_download_returns_404_without_a_full_copy(): void
    {
        [, $headers] = $this->login();
        $record = Record::factory()->create(['status' => 'A']); // no file_path

        $this->getJson("/api/v1/records/{$record->id}/download", $headers)->assertStatus(404);
    }

    public function test_record_resource_reports_can_download(): void
    {
        [$author, $authorHeaders] = $this->login(['role' => 'faculty']);
        [, $student] = $this->login();
        [, $librarian] = $this->login(['role' => 'librarian']);
        $record = $this->withPdf($author); // published, full copy

        // Downloads on + the reader may open the full copy -> canDownload true.
        $this->getJson("/api/v1/records/{$record->id}", $student)
            ->assertOk()
            ->assertJsonPath('data.attributes.canDownload', true);

        // A librarian turns downloads off -> canDownload false.
        $this->putJson('/api/v1/settings/global', ['allowDownload' => false], $librarian)->assertOk();
        $this->getJson("/api/v1/records/{$record->id}", $student)
            ->assertJsonPath('data.attributes.canDownload', false);
    }

    public function test_can_download_is_false_for_a_held_full_copy_seen_by_others(): void
    {
        [$author, $authorHeaders] = $this->login(['role' => 'faculty']);
        [, $student] = $this->login();
        $record = $this->withPdf($author, 'H'); // held full copy

        $this->getJson("/api/v1/records/{$record->id}", $student)
            ->assertJsonPath('data.attributes.canDownload', false);

        $this->getJson("/api/v1/records/{$record->id}", $authorHeaders)
            ->assertJsonPath('data.attributes.canDownload', true);
    }

    public function test_query_string_values_are_not_saved_as_preferences(): void
    {
        [, $headers] = $this->login();

        // Send valid JSON in the body but also a ?theme=hacked query parameter.
        // Only the JSON body must be persisted; the URL value must be ignored.
        $this->putJson('/api/v1/settings/me?theme=hacked', ['lang' => 'en'], $headers)
            ->assertOk()
            ->assertJsonPath('data.mine.lang', 'en');

        $saved = $this->getJson('/api/v1/settings', $headers)->json('data.mine');
        $this->assertArrayNotHasKey('theme', $saved);
        $this->assertSame('en', $saved['lang']);
    }

    public function test_download_route_is_rate_limited_to_30_per_minute(): void
    {
        [, $student] = $this->login();
        [$author] = $this->login(['role' => 'faculty']);
        $record = $this->withPdf($author);

        // Exhaust the 30-per-minute limit.
        for ($i = 0; $i < 30; $i++) {
            $this->get("/api/v1/records/{$record->id}/download", $student + ['Accept' => 'application/json'])
                ->assertOk();
        }

        // The 31st request within the same minute must be rejected with 429.
        $this->get("/api/v1/records/{$record->id}/download", $student + ['Accept' => 'application/json'])
            ->assertStatus(429);
    }
}
