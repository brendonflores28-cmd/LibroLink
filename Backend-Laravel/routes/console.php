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
