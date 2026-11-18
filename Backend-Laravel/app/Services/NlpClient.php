<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Talks to the Python NLP service (../nlp-service) over its REST API.
 *
 * Every method returns null when the service is down or answers with an
 * error, so callers can fall back (Reliability NFR: search still works with
 * keywords and the viewer still works without the assistant).
 */
class NlpClient
{
    private function http(?int $timeout = null): PendingRequest
    {
        $request = Http::baseUrl(rtrim(config('services.nlp.url'), '/'))
            ->acceptJson()
            ->connectTimeout(5) // a switched-off host must fail fast, so callers can fall back
            ->timeout($timeout ?? config('services.nlp.timeout'));

        if ($key = config('services.nlp.key')) {
            $request = $request->withHeaders(['X-Api-Key' => $key]);
        }

        return $request;
    }

    private function call(callable $send): ?array
    {
        try {
            $response = $send();

            if ($response->failed()) {
                Log::warning('NLP service error', ['status' => $response->status(), 'body' => $response->body()]);

                return null;
            }

            return $response->json();
        } catch (Throwable $e) {
            Log::warning('NLP service unreachable: '.$e->getMessage());

            return null;
        }
    }

    public function isUp(): bool
    {
        return $this->call(fn () => $this->http(3)->get('/health')) !== null;
    }

    /**
     * Extract text (with OCR for scanned pages), chunk, embed and index a PDF.
     * Returns {pages, chunks, ocrPages, keywords: [{word, weight}], summary}.
     */
    public function indexPdf(int $recordId, string $pdfContents, string $title, string $abstract, string $authors = ''): ?array
    {
        return $this->call(fn () => $this->http()
            ->attach('file', $pdfContents, "record-{$recordId}.pdf")
            ->post("/records/{$recordId}/index", ['title' => $title, 'abstract' => $abstract, 'authors' => $authors]));
    }

    /** Index only the title and abstract (records without a PDF yet). */
    public function indexAbstract(int $recordId, string $title, string $abstract, string $authors = ''): ?array
    {
        return $this->call(fn () => $this->http()
            ->put("/records/{$recordId}/abstract", ['title' => $title, 'abstract' => $abstract, 'authors' => $authors]));
    }

    /** Extracted text, one string per page (for OCR correction, FR-03). */
    public function pages(int $recordId): ?array
    {
        return $this->call(fn () => $this->http()->get("/records/{$recordId}/pages"));
    }

    /** Save corrected page text and re-index the record. */
    public function updatePages(int $recordId, array $pages): ?array
    {
        return $this->call(fn () => $this->http()->put("/records/{$recordId}/pages", ['pages' => $pages]));
    }

    public function forget(int $recordId): void
    {
        $this->call(fn () => $this->http(10)->delete("/records/{$recordId}"));
    }

    /**
     * Hybrid search (keywords + meaning). Returns best first:
     * [{record_id, score, matched_in, snippet, page, highlights}].
     */
    public function search(string $query, int $limit = 50, ?int $snippets = null): ?array
    {
        $body = ['query' => $query, 'k' => $limit] + ($snippets === null ? [] : ['snippets' => $snippets]);

        return $this->call(fn () => $this->http(30)->post('/search', $body))['results'] ?? null;
    }

    /** Records most similar to this one. Returns [{record_id, score}]. */
    public function related(int $recordId, int $limit = 5): ?array
    {
        return $this->call(fn () => $this->http(30)->get("/records/{$recordId}/related", ['k' => $limit]))['results'] ?? null;
    }

    /**
     * Retrieval-augmented answer from one paper (FR-09, FR-10).
     * Returns {answer, sources: [{page, text, score}], answered_by_llm, found}.
     */
    public function ask(int $recordId, string $question, array $history = []): ?array
    {
        return $this->call(fn () => $this->http()->post("/records/{$recordId}/ask", [
            'question' => $question,
            'history' => $history,
        ]));
    }
}
