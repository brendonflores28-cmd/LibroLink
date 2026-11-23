<?php

namespace App\Jobs;

use App\Models\Keyword;
use App\Models\Record;
use App\Services\BasicIndexer;
use App\Services\NlpClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Processing pipeline (Chapter 3): extract text (OCR when needed), chunk,
 * embed, then save the keywords and summary that come back (FR-03 to FR-05).
 *
 * Runs on the queue. With QUEUE_CONNECTION=database start a worker:
 *   php artisan queue:work
 * or set QUEUE_CONNECTION=sync to run it during the upload request.
 */
class IndexRecord implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 2;

    public function __construct(public int $recordId) {}

    public function handle(NlpClient $nlp): void
    {
        // Reading a long PDF (OCR, embeddings) can take minutes, also when the job runs inside the upload request
        @set_time_limit(900);

        $record = Record::find($this->recordId);

        if (! $record) {
            return;
        }

        $record->forceFill(['index_status' => 'processing'])->save();

        $disk = Storage::disk(config('librolink.records_disk'));

        $authors = (string) $record->author?->name;

        $result = $record->file_path && $disk->exists($record->file_path)
            ? $nlp->indexPdf($record->id, $disk->get($record->file_path), $record->title, $record->abstract, $authors)
            : $nlp->indexAbstract($record->id, $record->title, $record->abstract, $authors);

        // The NLP service could not be reached: make simple keywords and a summary here, so the paper stays usable.
        $basic = $result === null;
        $result ??= app(BasicIndexer::class)->index($record);

        if ($result === null) {
            $record->forceFill(['index_status' => 'failed'])->save();

            return;
        }

        if (! empty($result['summary'])) {
            $record->summary = $result['summary'];
        }

        $keywords = [];

        foreach (array_slice($result['keywords'] ?? [], 0, 10) as $item) {
            $word = mb_strtolower(trim($item['word'] ?? ''));

            if ($word !== '' && mb_strlen($word) <= 100) {
                $keywords[Keyword::firstOrCreate(['word' => $word])->id] = ['weight' => round((float) ($item['weight'] ?? 0), 4)];
            }
        }

        // Bibliographic data read from the PDF's own title page (only a PDF has it).
        // Keep a clean copy of the text (with its spaces) so Ask the PDF can still read it when the NLP service is off
        if (! $basic && $record->file_path && $disk->exists($record->file_path)) {
            $pages = $nlp->pages($record->id)['pages'] ?? [];
            app(\App\Services\PdfPages::class)->cache($disk->get($record->file_path), is_array($pages) ? $pages : []);
        }

        if (! $basic) {
            $citation = $result['citation'] ?? null;
            $record->citation_data = $record->file_path ? ($citation ?: null) : null;
            $record->pub_year = isset($citation['year']['value']) ? (int) $citation['year']['value'] : null;
        }

        $record->keywords()->sync($keywords);
        $record->forceFill(['index_status' => $basic ? 'basic' : 'indexed'])->save();
    }

    public function failed(): void
    {
        Record::whereKey($this->recordId)->update(['index_status' => 'failed']);
    }
}
