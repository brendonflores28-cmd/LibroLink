<?php

namespace App\Services;

use App\Models\Record;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Text of a record's PDF, one string per page, read inside Laravel.
 *
 * Used when the Python NLP service is not reachable, so Ask-the-PDF can still work.
 * Scanned PDFs without a text layer give empty pages (only the NLP service can OCR them).
 */
class PdfPages
{
    /** @return array<int, string> page number (1-based) => text */
    public function for(Record $record): array
    {
        if (! $record->file_path) {
            return [];
        }

        $disk = Storage::disk(config('librolink.records_disk'));

        if (! $disk->exists($record->file_path)) {
            return [];
        }

        // The cache key changes when the file changes (size + time), so a replaced PDF is read again.
        $key = sprintf('pdf-pages:%d:%d:%d', $record->id, $disk->size($record->file_path), $disk->lastModified($record->file_path));

        return Cache::remember($key, now()->addDays(30), fn () => $this->extract($disk->get($record->file_path)));
    }

    /** @return array<int, string> */
    public function extract(string $pdfContents): array
    {
        try {
            $config = new Config;
            $config->setRetainImageContent(false);

            $pages = [];
            foreach ((new Parser([], $config))->parseContent($pdfContents)->getPages() as $i => $page) {
                $text = trim(preg_replace('/[ \t]+/', ' ', preg_replace('/\R{2,}/', "\n", $page->getText())) ?? '');
                $pages[$i + 1] = $text;
            }

            return $pages;
        } catch (Throwable $e) {
            Log::warning('PDF text extraction failed: '.$e->getMessage());

            return [];
        }
    }
}
