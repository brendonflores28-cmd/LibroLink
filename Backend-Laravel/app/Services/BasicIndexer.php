<?php

namespace App\Services;

use App\Models\Record;

/**
 * Keywords and a short summary made inside Laravel, for when the Python NLP service cannot be reached
 * (for example the computer that hosts it is switched off during an upload).
 *
 * It is much simpler than the NLP service (no embeddings, no OCR, no citation data), but it leaves the record
 * usable: the paper can be searched by its keywords, and the assistant can answer from the PDF through Gemini.
 * The record gets the status "basic", and `php artisan records:reindex --missing` upgrades it to "indexed"
 * as soon as the NLP service is back.
 */
class BasicIndexer
{
    private const STOPWORDS = 'a about above after again against all also am an and any are as at be because been before being below
        between both but by can could did do does doing down during each few for from further had has have having he her here hers him his
        how i if in into is it its just me more most my no nor not now of off on once only or other our out over own same she should so some
        such than that the their them then there these they this those through to too under until up very was we were what when where which
        while who whom why will with would you your study studies research researcher researchers paper result results using used use based
        system systems one two three however thus therefore within among may might must shall upon via per et al chapter table figure page
        pages respondents respondent data new many much made make makes provide provides provided allow allows allowed show shows showed
        found also ang mga ng sa na at ay para ito nang';

    public function __construct(private PdfPages $pdf) {}

    /**
     * @return array{summary: string, keywords: array<int, array{word: string, weight: float}>}|null
     *                                                                                             null when the PDF has no readable text (a scan: only the NLP service can run OCR on it)
     */
    public function index(Record $record): ?array
    {
        $pages = $record->file_path ? array_slice($this->pdf->for($record), 0, 15, true) : [];
        $body = trim(implode("\n", $pages));

        if ($record->file_path && $body === '') {
            return null;
        }

        $abstract = trim((string) $record->abstract);

        return [
            'summary' => $this->summary($abstract !== '' ? $abstract : $body),
            'keywords' => $this->keywords($record->title.' '.$abstract, $body),
        ];
    }

    /** The first sentences of the abstract (or of the paper when there is no abstract), at most about 500 characters. */
    private function summary(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $summary = '';

        foreach (preg_split('/(?<=[.!?])\s+/u', $text) ?: [] as $i => $sentence) {
            if ($i >= 3 || mb_strlen($summary.' '.$sentence) > 500) {
                break;
            }

            $summary = trim($summary.' '.$sentence);
        }

        return $summary !== '' ? $summary : mb_strimwidth($text, 0, 500, '…');
    }

    /** The most repeated words and word pairs, counting the title and abstract three times. */
    private function keywords(string $head, string $body): array
    {
        $stop = array_flip(preg_split('/\s+/', trim(self::STOPWORDS)));
        $score = [];

        foreach ([[$head, 3], [$body, 1]] as [$text, $weight]) {
            preg_match_all('/\p{L}[\p{L}\-]{2,}/u', mb_strtolower($text), $m);
            $tokens = $m[0];

            foreach ($tokens as $i => $token) {
                if (isset($stop[$token])) {
                    continue;
                }

                $score[$token] = ($score[$token] ?? 0) + $weight;

                $next = $tokens[$i + 1] ?? null;

                if ($next !== null && ! isset($stop[$next])) {
                    $pair = $token.' '.$next;
                    $score[$pair] = ($score[$pair] ?? 0) + $weight;
                }
            }
        }

        // pairs count a little more than single words, and a word that is already inside a chosen pair is skipped
        $ranked = collect($score)
            ->filter(fn ($s) => $s >= 3)
            ->map(fn ($s, $word) => $s * (str_contains($word, ' ') ? 1.5 : 1))
            ->sortDesc();

        $chosen = [];

        foreach ($ranked as $word => $s) {
            if (! str_contains($word, ' ') && collect($chosen)->keys()->contains(fn ($c) => str_contains($c, ' ') && str_contains($c, $word))) {
                continue;
            }

            $chosen[$word] = $s;

            if (count($chosen) >= 10) {
                break;
            }
        }

        $max = max($chosen ?: [1]);

        return collect($chosen)
            ->map(fn ($s, $word) => ['word' => mb_substr($word, 0, 100), 'weight' => round($s / $max, 4)])
            ->values()
            ->all();
    }
}
