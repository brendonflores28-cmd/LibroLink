<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use App\Services\PdfPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A librarian uploads a PDF while the NLP service is switched off: the record must still become usable.
 */
class BasicIndexTest extends TestCase
{
    use RefreshDatabase;

    // The auth guard caches the user between requests inside one test, so reset it every time.
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function upload(array $pages): array
    {
        Storage::fake('local');
        Http::fake(['*' => fn () => throw new ConnectionException('NLP service is switched off')]);

        $this->app->instance(PdfPages::class, new class($pages) extends PdfPages
        {
            public function __construct(private array $fake) {}

            public function for(Record $record): array
            {
                return $this->fake;
            }
        });

        $librarian = User::factory()->create(['role' => 'librarian']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $librarian->email, 'password' => 'password'])->json('data.access_token');
        $record = Record::factory()->create([
            'user_id' => $librarian->id, 'status' => 'A', 'title' => 'Flood warning system for barangays',
            'abstract' => 'This study builds a flood warning system for barangays. Sensors measure the river level. The system sends an alert to residents. A fourth sentence that is left out.',
        ]);

        $this->post("/api/v1/records/{$record->id}/file", ['file' => UploadedFile::fake()->createWithContent('paper.pdf', '%PDF-1.4 test')],
            ['Authorization' => "Bearer $token", 'Accept' => 'application/json'])->assertOk();

        return [$record->fresh(), ['Authorization' => "Bearer $token"]];
    }

    public function test_an_upload_while_the_nlp_service_is_off_gets_basic_keywords_and_a_summary(): void
    {
        [$record] = $this->upload([
            1 => 'Flood warning system. The flood warning system sends an alert when the river level rises.',
            2 => 'The river level sensor reads the water height every minute. Residents of the barangay receive the alert.',
        ]);

        $this->assertSame('basic', $record->index_status);
        $this->assertStringStartsWith('This study builds a flood warning system for barangays.', $record->summary);
        $this->assertStringNotContainsString('fourth sentence', $record->summary);
        $this->assertContains('flood warning', $record->keywords->pluck('word')->all());
        $this->assertNull($record->citation_data, 'citation data is only read by the NLP service');
    }

    public function test_a_scanned_pdf_without_text_still_fails_because_only_the_nlp_service_can_ocr_it(): void
    {
        [$record] = $this->upload([1 => '', 2 => '']);

        $this->assertSame('failed', $record->index_status);
    }

    public function test_the_citation_says_when_it_will_be_available(): void
    {
        [$record, $headers] = $this->upload([1 => 'Flood warning system. The river level rises.']);

        $this->getJson("/api/v1/records/{$record->id}/citations", $headers)
            ->assertOk()
            ->assertJsonPath('data.available', false)
            ->assertJsonFragment(['message' => 'The title page of this PDF is read when the NLP service is online. Ask the librarian to run the re-index, or try again later.']);
    }
}
