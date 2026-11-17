<?php

namespace Tests\Feature;

use App\Jobs\IndexRecord;
use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Hybrid search: results carry the reason they matched; new records and PDFs are indexed automatically. */
class SmartSearchTest extends TestCase
{
    use RefreshDatabase;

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

    private function records(User $owner): array
    {
        $old = Record::factory()->create(['user_id' => $owner->id, 'title' => 'Swine monitoring', 'status' => 'A', 'pub_year' => 2023, 'created_at' => now()->subYear()]);
        $new = Record::factory()->create(['user_id' => $owner->id, 'title' => 'Pig farm sensors', 'status' => 'A', 'pub_year' => 2024, 'created_at' => now()]);
        $other = Record::factory()->create(['user_id' => $owner->id, 'title' => 'Mangrove carbon', 'status' => 'A', 'pub_year' => 2024, 'created_at' => now()->subMonths(3)]);

        return [$old, $new, $other];
    }

    private function fakeNlp(array $hits): void
    {
        Http::fake(['*' => Http::response(['results' => $hits])]);
    }

    public function test_results_say_why_they_matched_with_snippet_page_and_highlights(): void
    {
        [$user, $h] = $this->login();
        [$old, $new] = $this->records($user);
        $this->fakeNlp([
            ['record_id' => $old->id, 'score' => 0.9, 'matched_in' => ['title', 'pdf'], 'snippet' => 'Ear tag sensors monitor swine herds.', 'page' => 5, 'highlights' => ['swine']],
            ['record_id' => $new->id, 'score' => 0.6, 'matched_in' => ['meaning'], 'snippet' => null, 'page' => null, 'highlights' => []],
        ]);

        $r = $this->getJson('/api/v1/records/search?q=baboy', $h)->assertOk()
            ->assertJsonPath('meta.searchMode', 'hybrid')
            ->assertJsonPath('data.0.id', $old->id)
            ->assertJsonPath('data.0.attributes.match.page', 5)
            ->assertJsonPath('data.0.attributes.match.matchedIn', ['title', 'pdf'])
            ->assertJsonPath('data.0.attributes.match.highlights', ['swine'])
            ->assertJsonPath('data.1.attributes.match.page', null);
        $this->assertSame([2024, 2023], collect($r->json('meta.facets.years'))->pluck('year')->all());
    }

    public function test_sort_by_newest_year_filter_author_filter_and_pagination(): void
    {
        [$user, $h] = $this->login(['name' => 'Elsie Guibone']);
        [$old, $new, $other] = $this->records($user);
        $hits = [
            ['record_id' => $old->id, 'score' => 0.9, 'matched_in' => ['title']],
            ['record_id' => $new->id, 'score' => 0.8, 'matched_in' => ['title']],
            ['record_id' => $other->id, 'score' => 0.7, 'matched_in' => ['title']],
        ];
        $this->fakeNlp($hits);

        $this->getJson('/api/v1/records/search?q=swine&order=newest', $h)->assertOk()
            ->assertJsonPath('data.0.id', $new->id)->assertJsonPath('meta.order', 'newest');

        $this->getJson('/api/v1/records/search?q=swine&year=2023', $h)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $old->id);

        $this->getJson('/api/v1/records/search?q=swine&author=*Guibone*', $h)->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/records/search?q=swine&author=*Nobody*', $h)->assertOk()->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/records/search?q=swine&perPage=2&page=2', $h)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2);
    }

    public function test_an_empty_result_is_a_normal_empty_list(): void
    {
        [, $h] = $this->login();
        $this->fakeNlp([]);

        $this->getJson('/api/v1/records/search?q=capital%20of%20France', $h)->assertOk()
            ->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    public function test_keyword_fallback_matches_any_word_and_reports_why(): void
    {
        Http::fake(['*' => Http::response('down', 500)]);
        [$user, $h] = $this->login(['name' => 'Rhea Guibone']);
        Record::factory()->create(['user_id' => $user->id, 'title' => 'Flood early warning', 'abstract' => 'Sensors warn barangays. Floods are common.', 'status' => 'A']);
        Record::factory()->create(['user_id' => $user->id, 'title' => 'Crop yield', 'abstract' => 'wheat', 'status' => 'A']);

        $this->getJson('/api/v1/records/search?q=barangay%20flood', $h)->assertOk()
            ->assertJsonPath('meta.searchMode', 'keyword')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.attributes.match.matchedIn.0', 'title');
        $this->getJson('/api/v1/records/search?q=guibone', $h)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_new_records_and_uploaded_pdfs_are_indexed_automatically(): void
    {
        Queue::fake();
        Storage::fake('local');
        [$faculty, $fac] = $this->login(['role' => 'faculty']);
        [, $lib] = $this->login(['role' => 'librarian']);

        $created = $this->postJson('/api/v1/records', ['data' => [
            'attributes' => ['title' => 'New study', 'abstract' => 'About floods.'],
            'relationships' => ['user' => ['data' => ['id' => $faculty->id]]],
        ]], $fac)->assertCreated()->json('data.id');
        Queue::assertPushed(IndexRecord::class, fn ($job) => $job->recordId === $created);

        $viaUser = $this->postJson("/api/v1/users/{$faculty->id}/records", ['data' => [
            'attributes' => ['title' => 'Another study', 'abstract' => 'About rain.'],
            'relationships' => ['user' => ['data' => ['id' => $faculty->id]]],
        ]], $fac)->assertCreated()->json("data.id");
        Queue::assertPushed(IndexRecord::class, fn ($job) => $job->recordId === $viaUser);

        $this->post("/api/v1/records/{$created}/file", ['file' => UploadedFile::fake()->createWithContent('p.pdf', '%PDF-1.4 x')], $lib + ['Accept' => 'application/json'])->assertOk();
        Queue::assertPushed(IndexRecord::class, 3);
    }

    public function test_index_job_sends_the_author_name_and_stores_pdf_citation_data_and_year(): void
    {
        Storage::fake('local');
        $author = User::factory()->create(['name' => 'Elsie Guibone']);
        $record = Record::factory()->create(['user_id' => $author->id, 'file_path' => 'records/x.pdf']);
        Storage::disk('local')->put('records/x.pdf', '%PDF-1.4');
        Http::fake(['*' => Http::response([
            'keywords' => [], 'summary' => 'S',
            'citation' => ['title' => ['value' => 'T', 'page' => 1], 'year' => ['value' => '2025', 'page' => 1]],
        ])]);

        IndexRecord::dispatchSync($record->id);

        $record->refresh();
        $this->assertSame(2025, $record->pub_year);
        $this->assertSame('T', $record->citation_data['title']['value']);
        Http::assertSent(fn ($request) => str_contains($request->body(), 'Elsie Guibone'));
    }
}
