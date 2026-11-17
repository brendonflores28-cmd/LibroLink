<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LibraryFeaturesTest extends TestCase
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
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->json('data.access_token');

        return [$user, ['Authorization' => "Bearer $token"]];
    }

    private function record(User $owner, string $status = 'A'): Record
    {
        return Record::factory()->create(['user_id' => $owner->id, 'status' => $status]);
    }

    public function test_only_a_librarian_can_upload_a_pdf(): void
    {
        Storage::fake('local');
        Http::fake(['*' => Http::response(['keywords' => [['word' => 'flood', 'weight' => 0.9]], 'summary' => 'S'])]);

        [$librarian, $lib] = $this->login(['role' => 'librarian']);
        [, $manager] = $this->login(['is_manager' => true]);
        $record = $this->record($librarian);
        $pdf = UploadedFile::fake()->createWithContent('paper.pdf', '%PDF-1.4 test');

        $this->post("/api/v1/records/{$record->id}/file", ['file' => $pdf], $manager + ['Accept' => 'application/json'])
            ->assertStatus(403)
            ->assertJsonPath('errors.0.status', 403);

        $this->post("/api/v1/records/{$record->id}/file", ['file' => $pdf], $lib + ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.attributes.hasFullCopy', true);

        $this->assertSame('indexed', $record->fresh()->index_status);
        $this->assertSame(['flood'], $record->fresh()->keywords->pluck('word')->all());
    }

    public function test_faculty_can_request_a_hold_only_on_own_records_and_librarian_approves_it(): void
    {
        [$faculty, $fac] = $this->login(['role' => 'faculty']);
        [$librarian, $lib] = $this->login(['role' => 'librarian']);
        $mine = $this->record($faculty);
        $other = $this->record($librarian);
        $body = ['reason' => 'Pending journal submission', 'endsOn' => now()->addMonth()->toDateString()];

        $this->postJson("/api/v1/records/{$other->id}/holds", $body, $fac)->assertStatus(403);
        $hold = $this->postJson("/api/v1/records/{$mine->id}/holds", $body, $fac)->assertCreated();

        $this->patchJson('/api/v1/holds/'.$hold->json('data.id'), ['status' => 'approved'], $fac)->assertStatus(403);
        $this->patchJson('/api/v1/holds/'.$hold->json('data.id'), ['status' => 'approved'], $lib)->assertOk();

        $this->assertSame('H', $mine->fresh()->status);
    }

    public function test_held_full_copy_is_hidden_from_other_users(): void
    {
        Storage::fake('local');
        [$author] = $this->login(['role' => 'faculty']);
        [, $student] = $this->login();
        $record = $this->record($author, 'H');
        Storage::disk('local')->put('records/x.pdf', '%PDF-1.4');
        $record->forceFill(['file_path' => 'records/x.pdf'])->save();

        $this->get("/api/v1/records/{$record->id}/file", $student + ['Accept' => 'application/json'])->assertStatus(403);
    }

    public function test_search_falls_back_to_keywords_when_the_nlp_service_is_down(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        [$user, $headers] = $this->login();
        Record::factory()->create(['user_id' => $user->id, 'title' => 'Flood early warning', 'status' => 'A']);
        Record::factory()->create(['user_id' => $user->id, 'title' => 'Crop yield', 'abstract' => 'wheat', 'status' => 'A']);

        $this->getJson('/api/v1/records/search?q=flood', $headers)
            ->assertOk()
            ->assertJsonPath('meta.searchMode', 'keyword')
            ->assertJsonCount(1, 'data');
    }

    public function test_citations_and_audit_trail_permissions(): void
    {
        [$user, $headers] = $this->login();
        [, $manager] = $this->login(['is_manager' => true]);
        $record = $this->record($user);

        $this->getJson("/api/v1/records/{$record->id}/citations", $headers)
            ->assertOk()
            ->assertJsonPath('data.available', false) // no PDF: a message instead of a citation
            ->assertJsonStructure(['data' => ['message', 'fields', 'citations']]);

        $this->getJson('/api/v1/activity-logs', $headers)->assertStatus(403);
        $this->getJson('/api/v1/activity-logs', $manager)->assertOk();
    }

    public function test_sessions_are_listed_for_the_manager_and_can_be_ended(): void
    {
        [$user, $headers] = $this->login();
        [, $manager] = $this->login(['is_manager' => true]);
        $this->getJson('/api/v1/records', $headers)->assertOk();

        $sessions = $this->getJson('/api/v1/sessions', $manager)->assertOk();
        $this->assertGreaterThanOrEqual(2, count($sessions->json('data')));

        $id = collect($sessions->json('data'))->firstWhere('includes.user.id', $user->id)['id'];
        $this->deleteJson("/api/v1/sessions/{$id}", [], $manager)->assertOk();
        $this->getJson('/api/v1/records', $headers)->assertStatus(401);
    }
}
