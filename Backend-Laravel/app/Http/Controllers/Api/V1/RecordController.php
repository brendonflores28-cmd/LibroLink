<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\RecordFilter;
use App\Http\Requests\Api\V1\ReplaceRecordRequest;
use App\Http\Requests\Api\V1\StoreRecordRequest;
use App\Http\Requests\Api\V1\UpdateRecordRequest;
use App\Http\Resources\V1\RecordResource;
use App\Jobs\IndexRecord;
use App\Models\Record;
use App\Services\ActivityLogger;
use App\Services\CitationService;
use App\Services\NlpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @group Records
 *
 * Create, read, update and delete records (theses, capstones and faculty publications).
 */
class RecordController extends APIController
{
    /**
     * List records
     *
     * Returns a paginated list of records. Supports filtering, sorting and including the author.
     *
     * @queryParam status string Filter by status. Use a comma for several. Example: A,H
     * @queryParam title string Filter by title. Use * as a wildcard. Example: *crop*
     * @queryParam createdAt string A date, or a range as from,to. Example: 2026-01-01,2026-12-31
     * @queryParam sort string Sort by title, status, createdAt or updatedAt. Prefix with - for descending. Example: -createdAt
     * @queryParam include string Include related data. Example: author
     * @queryParam page integer The page number. Example: 1
     */
    public function index(RecordFilter $filters)
    {
        // Apply the filters from the URL (?status=A, ?title=*x*, ?include=author ...)
        return RecordResource::collection(
            Record::filter($filters)->paginate($this->perPage())->withQueryString()
        );
    }

    /**
     * GET /api/v1/records/{record}
     * Returns one record. Laravel loads it from the URL (route model binding)
     * and answers 404 by itself when it does not exist.
     */
    public function show(Record $record)
    {
        $record->load(array_values(array_filter(
            ['author', 'keywords'],
            fn ($relation) => $this->include($relation)
        )));

        ActivityLogger::log('view_record', $record);

        return new RecordResource($record);
    }

    /**
     * Create a record
     *
     * Managers can assign any author. Regular users can only create records for themselves.
     */
    public function store(StoreRecordRequest $request)
    {
        // Ask RecordPolicy::store() (checks the ability stored in the token)
        if ($this->isAble('store', Record::class)) {
            $record = Record::create($request->mappedAttributes() + ['status' => Record::PUBLISHED]);
            IndexRecord::dispatch($record->id);
            ActivityLogger::log('create_record', $record);

            return (new RecordResource($record))->response()->setStatusCode(201);
        }

        return $this->notAuthorized('You are not authorized to create that resource.');
    }

    /**
     * DELETE /api/v1/records/{record}
     * Deletes the record, but only if the policy allows it.
     */
    public function destroy(Record $record)
    {
        if ($this->isAble('delete', $record)) {
            app(NlpClient::class)->forget($record->id);
            ActivityLogger::log('delete_record', $record);
            $record->delete();

            return $this->ok('Record successfully deleted');
        }

        return $this->notAuthorized('You are not authorized to delete that resource.');
    }

    /**
     * PUT /api/v1/records/{record}
     * Replaces the whole record, but only if the policy allows it.
     */
    public function replace(ReplaceRecordRequest $request, Record $record)
    {
        if ($this->isAble('replace', $record)) {
            $record->update($request->mappedAttributes());
            $this->afterWrite($record);

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to replace that resource.');
    }

    /**
     * PATCH /api/v1/records/{record}
     * Updates only the fields that were sent, but only if the policy allows it.
     */
    public function update(UpdateRecordRequest $request, Record $record)
    {
        // Ask RecordPolicy::update() (the owner may update the record)
        if ($this->isAble('update', $record)) {
            $record->update($request->mappedAttributes());
            $this->afterWrite($record);

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to update that resource.');
    }

    /**
     * Search records
     *
     * Semantic search through the NLP service. Falls back to a title/abstract/keyword
     * search when the service is down. Accepts the same filters as the list.
     *
     * @queryParam q string required The search text. Example: flood
     */
    public function search(Request $request, RecordFilter $filters, NlpClient $nlp): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:500']]);

        $query = trim($request->query('q'));
        $base = Record::filter($filters)->with('keywords');
        $hits = $nlp->search($query, 200);
        $mode = 'semantic';

        if ($hits !== null) {
            $scores = collect($hits)->pluck('score', 'record_id');
            $records = $base->whereIn('id', $scores->keys())->get()
                ->each(fn (Record $r) => $r->match_score = max(0, (float) $scores[$r->id]))
                ->sortByDesc('match_score')
                ->values();
        } else {
            $mode = 'keyword';
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $query).'%';
            $records = $base->where(fn ($q) => $q
                ->where('title', 'like', $like)
                ->orWhere('abstract', 'like', $like)
                ->orWhereHas('keywords', fn ($k) => $k->where('word', 'like', $like)))
                ->latest('id')
                ->get();
        }

        ActivityLogger::log('search', details: ['query' => $query, 'mode' => $mode, 'results' => $records->count()]);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = $this->perPage();
        $paginator = new LengthAwarePaginator(
            $records->forPage($page, $perPage)->values(),
            $records->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return RecordResource::collection($paginator)
            ->additional(['meta' => ['searchMode' => $mode, 'query' => $query]])
            ->response();
    }

    /**
     * Related records
     *
     * Records most similar to this one (semantic), or sharing a keyword.
     */
    public function related(Record $record, NlpClient $nlp)
    {
        $hits = $nlp->related($record->id, 10);

        if ($hits !== null) {
            $scores = collect($hits)->pluck('score', 'record_id');
            $related = Record::whereIn('id', $scores->keys())->whereKeyNot($record->id)->with('keywords')->get()
                ->each(fn (Record $r) => $r->match_score = max(0, (float) $scores[$r->id]))
                ->sortByDesc('match_score')
                ->take(5)
                ->values();
        } else {
            $keywordIds = $record->keywords()->pluck('keywords.id');
            $related = Record::whereKeyNot($record->id)
                ->whereHas('keywords', fn ($k) => $k->whereIn('keywords.id', $keywordIds))
                ->with('keywords')->latest('id')->limit(5)->get();
        }

        return RecordResource::collection($related);
    }

    /**
     * Citations
     *
     * The record cited in APA 7, MLA 9, IEEE, Chicago and Harvard style, using only text printed in its PDF.
     */
    public function citations(Record $record, CitationService $citations): JsonResponse
    {
        ActivityLogger::log('cite', $record);

        return $this->ok('Citations', $citations->all($record));
    }

    /** Re-index when the text changed, then log the edit. */
    private function afterWrite(Record $record): void
    {
        if ($record->wasChanged(['title', 'abstract'])) {
            IndexRecord::dispatch($record->id);
        }

        ActivityLogger::log('update_record', $record);
    }
}
