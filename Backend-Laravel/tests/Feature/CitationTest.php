<?php

namespace Tests\Feature;

use App\Models\Record;
use App\Models\User;
use App\Services\CitationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Citations use only strings printed in the PDF; only the format changes. */
class CitationTest extends TestCase
{
    use RefreshDatabase;

    /** Text of the title page as the NLP service read it (line breaks included). */
    private const PAGE = "eSwine Farming: A QR Code-Driven Monitoring System for\nImprove Efficiency and Profitability\nBINAY, Glenda P.(1); ANONGOS, Chelsey M. (2); MANAYON, Ma. Angela F.(3)\nMindoro State University Bongabong Campus\nPublished 2024\nBachelor of Science in Information Technology";

    private function data(): array
    {
        return [
            'title' => ['value' => 'eSwine Farming: A QR Code-Driven Monitoring System for Improve Efficiency and Profitability', 'page' => 1],
            'authors' => [
                ['value' => 'BINAY, Glenda P.', 'family' => 'BINAY', 'given' => 'Glenda P.', 'page' => 1],
                ['value' => 'ANONGOS, Chelsey M.', 'family' => 'ANONGOS', 'given' => 'Chelsey M.', 'page' => 1],
                ['value' => 'MANAYON, Ma. Angela F.', 'family' => 'MANAYON', 'given' => 'Ma. Angela F.', 'page' => 1],
            ],
            'year' => ['value' => '2024', 'page' => 1],
            'institution' => ['value' => 'Mindoro State University Bongabong Campus', 'page' => 1],
            'degree' => ['value' => 'Bachelor of Science in Information Technology', 'page' => 1],
        ];
    }

    private function record(array $attributes = []): Record
    {
        return Record::factory()->create($attributes + [
            'file_path' => 'records/x.pdf', 'index_status' => 'indexed', 'citation_data' => $this->data(),
            'title' => 'A different title in the record',
        ]);
    }

    private static function squash(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    public function test_title_authors_and_year_are_verbatim_substrings_of_the_pdf_text_in_all_five_styles(): void
    {
        $pdf = self::squash(self::PAGE); // the PDF text, whitespace collapsed
        $result = app(CitationService::class)->all($this->record());

        $this->assertTrue($result['available']);
        $this->assertSame(['apa', 'mla', 'ieee', 'chicago', 'harvard'], array_keys($result['citations']));

        $data = $this->data();

        // 1. what the generator is given is printed in the PDF, character for character
        $this->assertStringContainsString($data['title']['value'], $pdf);
        $this->assertStringContainsString($data['year']['value'], $pdf);
        $this->assertStringContainsString($data['institution']['value'], $pdf);
        $this->assertStringContainsString($data['degree']['value'], $pdf);
        foreach ($data['authors'] as $author) {
            $this->assertStringContainsString($author['value'], $pdf);
        }

        // 2. what it prints keeps those strings untouched, in the printed order
        foreach ($result['citations'] as $style => $citation) {
            $text = $citation['text'];
            $this->assertStringContainsString($data['title']['value'], $text, "$style keeps the printed title");
            $this->assertStringContainsString('2024', $text, "$style keeps the year");
            $this->assertStringContainsString('Mindoro State University Bongabong Campus', $text);
            $this->assertStringNotContainsString('A different title in the record', $text, 'never the record field');

            $positions = array_map(fn ($f) => mb_strpos($text, $f), ['BINAY', 'ANONGOS', 'MANAYON']);
            if ($style === 'mla') {
                $this->assertNotFalse($positions[0], 'MLA names the first author, then et al.');
                continue;
            }
            $this->assertNotContains(false, $positions, "$style lists every author");
            $sorted = $positions;
            sort($sorted);
            $this->assertSame($sorted, $positions, "$style keeps the printed author order");
        }
    }

    public function test_style_formats(): void
    {
        $c = app(CitationService::class)->all($this->record())['citations'];

        $this->assertSame('BINAY, G. P., ANONGOS, C. M., & MANAYON, M. A. F. (2024). eSwine Farming: A QR Code-Driven Monitoring System for Improve Efficiency and Profitability. Bachelor of Science in Information Technology. Mindoro State University Bongabong Campus.', $c['apa']['text']);
        $this->assertStringContainsString('<i>eSwine Farming', $c['apa']['html']);
        $this->assertStringStartsWith('BINAY, Glenda P., et al. “eSwine Farming', $c['mla']['text']);
        $this->assertStringStartsWith('G. P. BINAY, C. M. ANONGOS, and M. A. F. MANAYON, “eSwine Farming', $c['ieee']['text']);
        $this->assertStringContainsString('Improve Efficiency and Profitability,” Bachelor of Science in Information Technology, Mindoro State University Bongabong Campus, 2024.', $c['ieee']['text']);
        $this->assertStringStartsWith('BINAY, Glenda P., Chelsey M. ANONGOS, and Ma. Angela F. MANAYON. 2024. “eSwine', $c['chicago']['text']);
        $this->assertStringStartsWith('BINAY, G. P., ANONGOS, C. M. and MANAYON, M. A. F. (2024) ', $c['harvard']['text']);
    }

    public function test_missing_fields_are_left_out_and_reported_not_found(): void
    {
        $data = $this->data();
        unset($data['year'], $data['authors'], $data['degree']);
        $result = app(CitationService::class)->all($this->record(['citation_data' => $data]));

        $found = collect($result['fields'])->pluck('found', 'key');
        $this->assertFalse($found['year']);
        $this->assertFalse($found['authors']);
        $this->assertFalse($found['adviser']);
        $this->assertTrue($found['title']);

        foreach ($result['citations'] as $citation) {
            $this->assertStringNotContainsString('2024', $citation['text']);
            $this->assertStringNotContainsString('n.d.', $citation['text']);
            $this->assertStringNotContainsString('Unknown', $citation['text']);
        }
    }

    public function test_record_without_a_pdf_gets_a_message_instead_of_a_citation(): void
    {
        $record = $this->record(['file_path' => null, 'citation_data' => null]);
        $result = app(CitationService::class)->all($record);

        $this->assertFalse($result['available']);
        $this->assertStringContainsString('A PDF is needed', $result['message']);
        $this->assertSame([], $result['citations']);
    }

    public function test_citations_endpoint(): void
    {
        $user = User::factory()->create();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json('data.access_token');
        $record = $this->record(['user_id' => $user->id]);

        $this->getJson("/api/v1/records/{$record->id}/citations", ['Authorization' => "Bearer $token"])
            ->assertOk()
            ->assertJsonPath('data.available', true)
            ->assertJsonStructure(['data' => ['fields', 'citations' => ['apa' => ['text', 'html'], 'mla', 'ieee', 'chicago', 'harvard']]]);
    }
}
