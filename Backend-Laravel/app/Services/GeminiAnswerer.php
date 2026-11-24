<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Record;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ask-the-PDF without the Python service: the whole PDF text (with page labels) goes to Gemini together
 * with the question and a strict prompt. Answers come only from the document; anything the document does
 * not support is replaced by the fixed "not in this document" sentence.
 *
 * It is the fallback of RecordChatController when the NLP service is down (for example when the computer
 * that runs it is switched off), so the public site keeps working on its own.
 */
class GeminiAnswerer
{
    /** (p. 3)  (p. 3, 6)  (p. 3, p. 6)  (pp. 3-5) */
    private const CITE = '/\(\s*pp?\.?\s*\d+(?:\s*[,;\-–]\s*(?:pp?\.?\s*)?\d+)*\s*\)/i';

    private const MAX_CHARS = 450000; // about 110k tokens: far below Gemini's context window

    public function __construct(private readonly PdfPages $pages) {}

    public function isConfigured(): bool
    {
        return (bool) config('services.gemini.key');
    }

    private function systemPrompt(): string
    {
        $fixed = ChatMessage::NOT_FOUND;

        return <<<PROMPT
You are a careful research assistant. You answer questions about ONE PDF document. The page-labelled text you are given is the ONLY source of facts.
How to answer:
- Understand what the user really asks, then answer it directly in your own clear words. Do not just copy sentences: explain, connect and summarize what the document says.
- You may reason over the text: combine facts from several pages, compare them, and state what they imply (for example, describe the contribution of a person or of the study from the objectives, findings and conclusions). Say "the document suggests" when you infer rather than quote.
- Every fact must come from the document. Never add outside knowledge, definitions, examples or opinions the document does not support. Copy numbers, names and terms exactly as written.
- If the document only partly answers, answer the part it supports and say plainly what it does not state.
- Language: the user may write in English, Filipino/Tagalog or Taglish, and may misspell words. Understand the meaning even when words are misspelled or abbreviated, and reply in the same language the user used (Tagalog question, Tagalog answer). Keep names, numbers and technical terms exactly as written in the document.
- If the user asks about a specific person, product, place, method or topic that the document does not mention (for example a car brand in a study about mental health), reply with "NOT_IN_PDF: " followed by ONE short sentence in the user's language that names that thing and says it is not part of this study, plus a few words on what the study is about. Example: "NOT_IN_PDF: Mercedes-Benz is not part of this study; this paper is about university mental health initiatives."
- If the request is a greeting, small talk, math, a joke, a poem or any general-knowledge question not about this document, reply with exactly this sentence and nothing else: "{$fixed}"
- After each statement cite its page as (p. N), using the page labels in the text.
- Format: start with a one-sentence direct answer, then up to 5 short bullet points ("- ") if there is more to say. Plain text only, no bold or headings. Keep it under 160 words.
PROMPT;
    }

    /**
     * @param  array<int, array{question: string, answer: string}>  $history
     * @return array{answer: string, sources: array, answered_by_llm: bool, found: bool}|null null when it cannot answer at all
     */
    public function answer(Record $record, string $question, array $history = []): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $pages = array_filter($this->pages->for($record), fn ($t) => trim($t) !== '');

        if ($pages === []) {
            return $this->refused('This PDF has no readable text yet, so I cannot answer from it.');
        }

        $document = $this->document($pages);
        $prompt = $this->prompt($question, $history, $document);

        $text = $this->generate($prompt);

        // Every model is busy or over its quota: still give the reader the best-matching passages of the paper.
        if ($text === null) {
            return $this->passageAnswer($pages, $question, $record);
        }

        $text = $this->cleanCitations(trim($text), array_keys($pages));

        // The model says the thing asked about is not in this study: show that specific sentence, not the generic refusal.
        if (preg_match('/^NOT_IN_PDF:\s*(.+)$/su', $text, $notIn)) {
            return $this->refused(trim($notIn[1]));
        }

        if ($text === '' || trim($text) === ChatMessage::NOT_FOUND || ! $this->isSupported($text, $pages)) {
            return $this->refused();
        }

        $cited = [];
        preg_match_all(self::CITE, $text, $matches);
        foreach ($matches[0] as $group) {
            foreach (preg_split('/\D+/', $group, -1, PREG_SPLIT_NO_EMPTY) as $n) {
                $cited[(int) $n] = true;
            }
        }
        ksort($cited);

        $sources = [];
        foreach (array_keys($cited) as $n) {
            if (isset($pages[$n])) {
                $sources[] = ['page' => $n, 'text' => mb_substr($pages[$n], 0, 400), 'score' => 1.0];
            }
        }

        return ['answer' => $text, 'sources' => $sources, 'answered_by_llm' => true, 'found' => true];
    }

    private const GENERIC = '/\b(summar\w*|overview|about this|main (finding|result|point)s?|findings?|results?|conclusions?|buod|resulta|natuklasan|konklusyon|tungkol saan)\b/iu';

    private const STOP = 'the a an and or of to in on for with by from at is are was were be been this that these those what which who whom how why when where does did do it its as about study paper document used use';

    /**
     * Last resort when no model can answer: the sentences of the paper that share the most words with the question,
     * each with its page. No text is invented; a question with no word in common (and not a general one) is refused.
     *
     * @param  array<int, string>  $pages
     */
    private function passageAnswer(array $pages, string $question, Record $record): array
    {
        $stop = array_flip(explode(' ', self::STOP));
        preg_match_all('/\p{L}[\p{L}\-]{2,}/u', mb_strtolower($question), $m);
        $words = array_values(array_unique(array_filter($m[0], fn ($w) => ! isset($stop[$w]))));

        // A general question ("summarize this study", "main findings"): the abstract of the record is the best short answer.
        $abstract = trim(preg_replace('/\s+/u', ' ', (string) ($record->abstract ?: $record->summary)) ?? '');
        if ($abstract !== '' && preg_match(self::GENERIC, $question)) {
            return [
                'answer' => "The AI assistant is busy right now, so here is the abstract of this paper:\n".mb_strimwidth($abstract, 0, 1200, '…'),
                'sources' => [],
                'answered_by_llm' => false,
                'found' => true,
            ];
        }

        $scored = [];
        foreach ($pages as $n => $text) {
            foreach (preg_split('/(?<=[.!?])\s+/u', preg_replace('/\s+/u', ' ', $text) ?? '') ?: [] as $sentence) {
                $lower = mb_strtolower($sentence);
                $hits = count(array_filter($words, fn ($w) => str_contains($lower, $w)));
                if ($hits > 0 && mb_strlen($sentence) > 30) {
                    $scored[] = ['page' => $n, 'text' => $sentence, 'hits' => $hits];
                }
            }
        }

        if ($scored === [] && preg_match(self::GENERIC, $question)) {
            // a general question ("summarize this study"): the opening of the paper
            foreach (array_slice($pages, 0, 2, true) as $n => $text) {
                $scored[] = ['page' => $n, 'text' => mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, 600, '…'), 'hits' => 1];
            }
        }

        if ($scored === []) {
            return $this->refused();
        }

        usort($scored, fn ($a, $b) => [$b['hits'], $a['page']] <=> [$a['hits'], $b['page']]);
        $top = array_slice($scored, 0, 3);
        usort($top, fn ($a, $b) => $a['page'] <=> $b['page']);

        $lines = array_map(fn ($p) => '- '.mb_strimwidth($p['text'], 0, 450, '…')." (p. {$p['page']})", $top);
        $sources = array_map(fn ($p) => ['page' => $p['page'], 'text' => mb_substr($p['text'], 0, 400), 'score' => 0.5], $top);

        return [
            'answer' => "The AI assistant is busy right now, so here are the passages of the paper that best match your question:\n".implode("\n", $lines),
            'sources' => $sources,
            'answered_by_llm' => false,
            'found' => true,
        ];
    }

    private function refused(string $message = ChatMessage::NOT_FOUND): array
    {
        return ['answer' => $message, 'sources' => [], 'answered_by_llm' => false, 'found' => false];
    }

    /** @param array<int, string> $pages */
    private function document(array $pages): string
    {
        $out = '';
        foreach ($pages as $n => $text) {
            $chunk = "[Page {$n}]\n{$text}\n\n";
            if (strlen($out) + strlen($chunk) > self::MAX_CHARS) {
                break;
            }
            $out .= $chunk;
        }

        return $out;
    }

    private function prompt(string $question, array $history, string $document): string
    {
        $lines = [];
        foreach (array_slice($history, -4) as $turn) {
            $lines[] = 'Earlier question: '.($turn['question'] ?? '');
            $lines[] = 'Earlier answer: '.($turn['answer'] ?? '');
        }

        return "Document text:\n\n{$document}\n".($lines ? implode("\n", $lines)."\n\n" : '')."Question: {$question}";
    }

    /**
     * Asks the models two at a time (at the same moment) and takes the first good answer in priority order.
     * The free Gemini tier is often busy (503) or out of quota (429) for one model while another answers, so asking two
     * together is faster and more reliable than asking one after the other. Two rounds at most, about 25 seconds.
     */
    private function generate(string $prompt): ?string
    {
        // The configured model first, then models that were answering when this list was written (they work even if the
        // server still holds an older cached configuration), then the configured fallbacks.
        $models = array_values(array_unique(array_filter([
            config('services.gemini.model'),
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
            ...(array) config('services.gemini.fallbacks'),
        ])));

        $payload = [
            'system_instruction' => ['parts' => [['text' => $this->systemPrompt()]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 1000, 'thinkingConfig' => ['thinkingBudget' => 0]],
        ];
        $key = config('services.gemini.key');
        $deadline = microtime(true) + 26; // the web server gives up at 60 s; the passage answer must still fit

        foreach (array_chunk($models, 2) as $group) {
            $left = (int) floor($deadline - microtime(true));
            if ($left < 4) {
                break;
            }

            try {
                $responses = Http::pool(function ($pool) use ($group, $payload, $key, $left) {
                    foreach ($group as $model) {
                        $pool->as($model)->withHeaders(['x-goog-api-key' => $key])->acceptJson()->timeout(min(13, $left))
                            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);
                    }
                });
            } catch (Throwable $e) {
                Log::warning('Gemini unreachable: '.$e->getMessage());

                continue;
            }

            foreach ($group as $model) {
                $response = $responses[$model] ?? null;

                if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()) {
                    $parts = $response->json('candidates.0.content.parts') ?? [];
                    $text = trim(implode('', array_map(fn ($p) => $p['text'] ?? '', $parts)));

                    if ($text !== '') {
                        return $text;
                    }
                } else {
                    Log::warning('Gemini error', ['model' => $model, 'status' => $response instanceof \Illuminate\Http\Client\Response ? $response->status() : 'no answer']);
                }
            }
        }

        return null;
    }

    /** Keep only citations of pages that exist in the PDF; drop a citation left empty. */
    private function cleanCitations(string $answer, array $pageNumbers): string
    {
        $ok = array_flip($pageNumbers);

        $out = preg_replace_callback(self::CITE, function ($m) use ($ok) {
            $keep = [];
            foreach (preg_split('/\D+/', $m[0], -1, PREG_SPLIT_NO_EMPTY) as $n) {
                if (isset($ok[(int) $n])) {
                    $keep[$n] = $n;
                }
            }

            return $keep ? '(p. '.implode(', ', $keep).')' : '';
        }, $answer);

        return trim(preg_replace(['/[ \t]{2,}/', '/\s+([.,;])/'], [' ', '$1'], $out ?? $answer) ?? $answer);
    }

    /** The answer must rest on the document: every number appears in it, and most content words do too. */
    private function isSupported(string $answer, array $pages): bool
    {
        $source = mb_strtolower(implode(' ', $pages));
        $body = preg_replace(self::CITE, ' ', $answer) ?? $answer;

        preg_match_all('/\d[\d.,]*\d|\d/', $body, $numbers);
        foreach ($numbers[0] as $number) {
            if (! str_contains($source, $number)) {
                return false;
            }
        }

        // An answer in Filipino shares few words with an English paper: only the numbers (checked above) can be verified.
        if (preg_match('/\b(ang|ng|mga|sa|ay|na|ito|nito|para|ayon|batay|pag-aaral|resulta)\b.*\b(ang|ng|mga|sa|ay|na|ito|nito|para|ayon|batay|pag-aaral|resulta)\b/iu', $body)) {
            return true;
        }

        preg_match_all('/[a-z][a-z\-\']{3,}/i', mb_strtolower($body), $words);
        $stop = array_flip(explode(' ', 'that this with from have been were their they which study document paper according also into than then there these those such does about between during after before because however therefore based shows show state states stated suggests suggest'));
        $content = array_values(array_unique(array_filter($words[0], fn ($w) => ! isset($stop[$w]))));

        if ($content === []) {
            return false;
        }

        $found = 0;
        foreach ($content as $w) {
            $stem = strlen($w) > 5 ? substr($w, 0, -1) : $w;
            if (str_contains($source, $stem)) {
                $found++;
            }
        }

        return $found / count($content) >= 0.5;
    }
}
