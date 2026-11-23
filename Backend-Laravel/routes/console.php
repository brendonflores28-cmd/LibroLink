<?php

use Illuminate\Foundation\Inspiring;
use App\Jobs\IndexRecord;
use App\Models\AccessHold;
use App\Models\Record;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Release access holds whose end date has passed (record status H goes back to A).
*/
Artisan::command('records:release-holds', function () {
    $released = 0;

    AccessHold::with('record')
        ->where('status', 'approved')
        ->whereDate('ends_on', '<', now()->toDateString())
        ->each(function (AccessHold $hold) use (&$released) {
            $hold->forceFill(['status' => 'released'])->save();

            $stillHeld = AccessHold::where('record_id', $hold->record_id)
                ->where('status', 'approved')
                ->whereDate('ends_on', '>=', now()->toDateString())
                ->exists();

            if (! $stillHeld && $hold->record?->status === Record::ON_HOLD) {
                $hold->record->forceFill(['status' => Record::PUBLISHED])->save();
            }

            $released++;
        });

    $this->info("Released {$released} hold(s).");
})->purpose('Release access holds whose end date has passed');

Schedule::command('records:release-holds')->daily();

/*
| Send every record (or one: --id=5) to the NLP service: summary, keywords, embeddings.
| --missing only sends records that are not indexed yet.
*/
Artisan::command('records:reindex {--id=} {--missing}', function () {
    $ids = Record::query()
        ->when($this->option('id'), fn ($q, $id) => $q->whereKey($id))
        ->when($this->option('missing'), fn ($q) => $q->where('index_status', '!=', 'indexed'))
        ->pluck('id');

    $bar = $this->output->createProgressBar($ids->count());
    $ids->each(function ($id) use ($bar) {
        IndexRecord::dispatchSync($id);
        $bar->advance();
    });
    $bar->finish();

    $this->newLine();
    $this->info("Indexed {$ids->count()} record(s).");
})->purpose('Index records in the NLP service');

/*
| Save a clean copy of the text of every PDF (made by the NLP service, with the spaces between words), so that
| Ask the PDF keeps reading good text when the NLP service is off. Needs the NLP service to be running.
| The files are written to storage/app/private/pages and can be copied to the live server.
*/
Artisan::command('records:cache-pages {--id=}', function () {
    $nlp = app(\App\Services\NlpClient::class);
    $pdf = app(\App\Services\PdfPages::class);
    $disk = \Illuminate\Support\Facades\Storage::disk(config('librolink.records_disk'));
    $saved = 0;

    Record::query()->whereNotNull('file_path')
        ->when($this->option('id'), fn ($q, $id) => $q->whereKey($id))
        ->each(function (Record $record) use ($nlp, $pdf, $disk, &$saved) {
            if (! $disk->exists($record->file_path)) {
                return;
            }

            $pages = $nlp->pages($record->id)['pages'] ?? [];

            if (is_array($pages) && $pages !== []) {
                $pdf->cache($disk->get($record->file_path), $pages);
                $saved++;
            } else {
                $this->warn("No text from the NLP service for record {$record->id}");
            }
        });

    $this->info("Saved the clean text of {$saved} PDF(s).");
})->purpose('Save clean PDF text for Ask the PDF');
