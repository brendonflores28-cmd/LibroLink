<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ask-the-PDF keeps working on the site itself when the NLP service (the PC) is switched off. */
class GeminiFallbackTest extends TestCase
{
    use RefreshDatabase;

    /** A tiny one-page PDF with real text, built by hand so no PDF library is needed in the test. */
    private function pdf(string $text): string
    {
        $stream = "BT /F1 12 Tf 72 720 Td ({$text}) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1)." 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }

        return $out."trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    }

    private function setUpRecord(string $pdfText = 'Stratified random sampling was used with 120 respondents from three coastal barangays.'): array
    {
        Storage::fake('local');
        Storage::disk('local')->put('records/x.pdf', $this->pdf($pdfText));

        $user = User::factory()->create();
        $record = Record::factory()->create(['user_id' => $user->id, 'status' => 'A', 'file_path' => 'records/x.pdf', 'index_status' => 'pending']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json('data.access_token');

        return [$record, ['Authorization' => "Bearer $token"]];
    }

    private function fakeGemini(string $answer): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $answer]]]]]]),
            '*' => Http::response('down', 503),
        ]);
    }

    public function test_it_answers_from_the_pdf_text_when_the_nlp_service_is_off(): void
    {
        config(['services.gemini.key' => 'test-key']);
        [$record, $h] = $this->setUpRecord();
        $this->fakeGemini('Stratified random sampling was used (p. 1, p. 9).');

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'What sampling method was used?'], $h)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', true)
            ->assertJsonPath('data.message.attributes.answeredByLlm', true)
            ->assertJsonPath('data.message.attributes.sources.0.page', 1)
            ->assertJsonCount(1, 'data.message.attributes.sources')
            ->assertSee('Stratified random sampling', false);

        // the page 9 that the model made up was removed from the citation
        $this->assertStringNotContainsString('p. 9', ChatMessage::first()->answer);
    }

    public function test_when_every_model_is_busy_the_best_matching_passages_are_returned(): void
    {
        config(['services.gemini.key' => 'test-key']);
        [$record, $h] = $this->setUpRecord();
        Http::fake(['*' => Http::response(['error' => ['message' => 'quota']], 429)]);

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'What sampling method was used?'], $h)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', true)
            ->assertJsonPath('data.message.attributes.answeredByLlm', false)
            ->assertJsonPath('data.message.attributes.sources.0.page', 1)
            ->assertSee('Stratified random sampling', false)
            ->assertSee('busy right now', false);
    }

    public function test_the_clean_text_from_the_nlp_service_is_used_when_the_pdf_has_no_spaces(): void
    {
        config(['services.gemini.key' => 'test-key']);
        // some PDFs draw every letter alone, and the PHP reader then returns the words glued together
        [$record, $h] = $this->setUpRecord('Stratifiedrandomsamplingwasusedwith120respondentsfromthreecoastalbarangays.');
        app(\App\Services\PdfPages::class)->cache(
            Storage::disk('local')->get('records/x.pdf'),
            [1 => 'Stratified random sampling was used with 120 respondents from three coastal barangays.']
        );
        Http::fake(['*' => Http::response(['error' => ['message' => 'quota']], 429)]);

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'What sampling was used?'], $h)
            ->assertCreated()
            ->assertSee('Stratified random sampling was used with 120 respondents', false);
    }

    public function test_a_general_question_gets_the_abstract_when_every_model_is_busy(): void
    {
        config(['services.gemini.key' => 'test-key']);
        [$record, $h] = $this->setUpRecord();
        $record->update(['abstract' => 'This study used stratified random sampling with 120 respondents.']);
        Http::fake(['*' => Http::response(['error' => ['message' => 'quota']], 429)]);

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'Summarize this study'], $h)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', true)
            ->assertJsonPath('data.message.attributes.answeredByLlm', false)
            ->assertSee('This study used stratified random sampling with 120 respondents.', false);
    }

    public function test_a_question_with_no_word_in_common_is_refused_when_every_model_is_busy(): void
    {
        config(['services.gemini.key' => 'test-key']);
        [$record, $h] = $this->setUpRecord();
        Http::fake(['*' => Http::response(['error' => ['message' => 'quota']], 429)]);

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'What is the capital of France?'], $h)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', false)
            ->assertJsonPath('data.message.attributes.answer', ChatMessage::NOT_FOUND);
    }

    public function test_the_fixed_message_comes_back_when_the_pdf_has_no_answer(): void
    {
        config(['services.gemini.key' => 'test-key']);
        [$record, $h] = $this->setUpRecord();
        $this->fakeGemini(ChatMessage::NOT_FOUND);

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'What is the capital of France?'], $h)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', false)
            ->assertJsonPath('data.message.attributes.answer', ChatMessage::NOT_FOUND);
    }

    public function test_an_answer_with_facts_that_are_not_in_the_pdf_is_discarded(): void
    {
        config(['services.gemini.key' => 'test-key']);
        [$record, $h] = $this->setUpRecord();
        $this->fakeGemini('The study had 999 respondents and used quota sampling in Paris (p. 1).');

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'How many respondents?'], $h)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', false);
    }

    public function test_without_a_gemini_key_and_without_the_nlp_service_the_user_is_told_to_wait(): void
    {
        config(['services.gemini.key' => null]);
        [$record, $h] = $this->setUpRecord();
        Http::fake(['*' => Http::response('down', 503)]);

        $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => 'What sampling method was used?'], $h)
            ->assertStatus(409);
    }
}
