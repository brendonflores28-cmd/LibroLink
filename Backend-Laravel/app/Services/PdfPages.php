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
 *
 * Two sources, best first:
 *  1. A clean copy of the text made by the NLP service (PyMuPDF, with OCR for scans), saved as
 *     pages/<sha1 of the PDF>.json when the PDF was indexed (see cache()). It keeps the spaces between words.
 *  2. The text that the PHP PDF reader finds. Some PDFs draw every letter on its own, and then the reader
 *     returns words without spaces; scanned PDFs without a text layer give empty pages.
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
        $key = sprintf('pdf-pages-v2:%d:%d:%d', $record->id, $disk->size($record->file_path), $disk->lastModified($record->file_path));

        return Cache::remember($key, now()->addDays(30), function () use ($record, $disk) {
            $bytes = $disk->get($record->file_path);
            $clean = $this->cached(sha1($bytes));

            return $clean ?: $this->extract($bytes);
        });
    }

    /** The clean text saved for a PDF with this fingerprint, if there is one. @return array<int, string>|null */
    public function cached(string $sha1): ?array
    {
        $disk = Storage::disk(config('librolink.records_disk'));
        $path = "pages/{$sha1}.json";

        if (! $disk->exists($path)) {
            return null;
        }

        $data = json_decode((string) $disk->get($path), true);

        if (! is_array($data) || $data === []) {
            return null;
        }

        $pages = [];
        foreach (array_values($data) as $i => $text) {
            $pages[$i + 1] = (string) $text;
        }

        return $pages;
    }

    /** Saves the clean page texts of a PDF (called with the answer of the NLP service). @param  array<int, string>  $pages */
    public function cache(string $pdfContents, array $pages): void
    {
        if ($pages === []) {
            return;
        }

        Storage::disk(config('librolink.records_disk'))->put('pages/'.sha1($pdfContents).'.json', json_encode(array_values($pages), JSON_UNESCAPED_UNICODE));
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
