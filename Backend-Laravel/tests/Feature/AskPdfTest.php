<?php

namespace Tests\Feature;

use App\Models\ChatMessage;
use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The fixed "not in this document" reply is stored and flagged so the page can show it as a neutral notice. */
class AskPdfTest extends TestCase
{
    use RefreshDatabase;

    private function ask(string $question, array $nlpReply): \Illuminate\Testing\TestResponse
    {
        Http::fake(['*' => Http::response($nlpReply)]);
        $user = User::factory()->create();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json('data.access_token');
        $record = Record::factory()->create(['user_id' => $user->id, 'status' => 'A', 'file_path' => 'records/x.pdf', 'index_status' => 'indexed']);

        return $this->postJson("/api/v1/records/{$record->id}/ask", ['question' => $question], ['Authorization' => "Bearer $token"]);
    }

    public function test_the_fixed_message_is_returned_and_flagged_as_not_found(): void
    {
        $this->ask('what is 2+2', ['answer' => ChatMessage::NOT_FOUND, 'sources' => [], 'answered_by_llm' => false, 'found' => false])
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.answer', "I can't find an answer to that in this document. Please ask about the content of this PDF.")
            ->assertJsonPath('data.message.attributes.found', false)
            ->assertJsonPath('data.message.attributes.sources', []);
    }

    public function test_an_answer_from_the_pdf_is_flagged_as_found_and_keeps_its_pages(): void
    {
        $reply = ['answer' => "Matching passages from the PDF:\n- “They used stratified random sampling.” (p. 3)", 'sources' => [['page' => 3, 'text' => 'stratified random sampling', 'score' => 0.8]], 'answered_by_llm' => false, 'found' => true];

        $this->ask('What sampling method was used?', $reply)
            ->assertCreated()
            ->assertJsonPath('data.message.attributes.found', true)
            ->assertJsonPath('data.message.attributes.sources.0.page', 3);
    }
}
