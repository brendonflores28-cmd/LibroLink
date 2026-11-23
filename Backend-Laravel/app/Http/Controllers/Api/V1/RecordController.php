<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\RecordFilter;
use App\Http\Requests\Api\V1\ReplaceRecordRequest;
use App\Http\Requests\Api\V1\StoreRecordRequest;
use App\Http\Requests\Api\V1\UpdateRecordRequest;
use App\Http\Resources\V1\RecordResource;
use App\Jobs\IndexRecord;
use App\Models\Record;
use App\Permissions\V1\Abilities;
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
        )->additional(['meta' => ['facets' => ['years' => Record::whereNotNull('pub_year')
            ->selectRaw('pub_year as year, count(*) as total')->groupBy('pub_year')->orderByDesc('pub_year')->get()
            ->map(fn ($y) => ['year' => (int) $y->year, 'count' => (int) $y->total])->values()]]]);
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
     * Deleted records
     *
     * The records that were deleted and can still be restored. Librarian and manager only.
     */
    public function trashed(Request $request)
    {
        if (! $request->user()->tokenCan(Abilities::DeleteRecord)) {
            return $this->notAuthorized();
        }

        return RecordResource::collection(
            Record::onlyTrashed()->with(['keywords', 'author'])->latest('deleted_at')->paginate($this->perPage())->withQueryString()
        );
    }

    /**
     * Restore a deleted record
     *
     * Brings a deleted record back, with its PDF, keywords and chats.
     */
    public function restore(Request $request, int $id)
    {
        $record = Record::onlyTrashed()->findOrFail($id);

        if (! $this->isAble('delete', $record)) {
            return $this->notAuthorized('You are not authorized to restore that resource.');
        }

        $record->restore();
        ActivityLogger::log('restore_record', $record);

        return $this->ok('Record successfully restored', new RecordResource($record->load(['keywords', 'author'])));
    }

    /**
     * DELETE /api/v1/records/{record}
     * Deletes the record, but only if the policy allows it. The record is kept (soft delete)
     * and can be restored with POST /records/{id}/restore.
     */
    public function destroy(Record $record)
    {
        if ($this->isAble('delete', $record)) {
            // the search index entry is kept on purpose, so a restored record is searchable again at once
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
     * Hybrid smart search: keyword matching (title, abstract, authors, keywords, PDF text; typos, plurals,
     * synonyms, English and Taglish) merged with semantic matching from the NLP service. Every result says why
     * it matched (snippet, page inside the PDF, matched fields). Falls back to a plain keyword search when the
     * service is down.
     *
     * @queryParam q string required The search text. Example: flood warning
     * @queryParam order string relevance (default) or newest. Example: newest
     * @queryParam year integer Only records whose PDF prints this year. Example: 2024
     * @queryParam author string Author name; use * as a wildcard. Example: *Guibone*
     * @queryParam page integer The page number. Example: 1
     */
    public function search(Request $request, RecordFilter $filters, NlpClient $nlp): JsonResponse
    {
        $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:500'],
            'order' => ['nullable', 'in:relevance,newest'],
            'year' => ['nullable', 'regex:/^\d{4}(,\d{4})*$/'],
        ]);

        $query = trim($request->query('q'));
        $order = $request->query('order', 'relevance');
        $page = max(1, (int) $request->query('page', 1));
        $perPage = $this->perPage();

        $hits = $nlp->search($query, 200, $order === 'newest' ? 200 : min(200, $page * $perPage));
        $mode = 'hybrid';
        $base = fn () => Record::filter($filters)->with(['keywords', 'author']);

        if ($hits !== null) {
            $byId = collect($hits)->keyBy('record_id');
            $facetYears = Record::whereIn('id', $byId->keys())->whereNotNull('pub_year')
                ->selectRaw('pub_year as year, count(*) as total')->groupBy('pub_year')->orderByDesc('pub_year')->get();
            $records = $base()->whereIn('id', $byId->keys())->get()
                ->each(function (Record $r) use ($byId) {
                    $hit = $byId[$r->id];
                    $r->match_score = max(0, (float) $hit['score']);
                    $r->match = [
                        'matchedIn' => $hit['matched_in'] ?? [],
                        'snippet' => $hit['snippet'] ?? null,
                        'page' => $hit['page'] ?? null,
                        'highlights' => $hit['highlights'] ?? [],
                    ];
                })
                ->sortBy(fn (Record $r) => -$r->match_score);
        } else {
            $mode = 'keyword';
            [$records, $facetYears] = $this->keywordFallback($query, $base);
        }

        $records = $order === 'newest'
            ? $records->sortByDesc(fn (Record $r) => [$r->created_at->timestamp, $r->id])->values()
            : $records->values();

        ActivityLogger::log('search', details: ['query' => $query, 'mode' => $mode, 'results' => $records->count()]);

        $paginator = new LengthAwarePaginator(
            $records->forPage($page, $perPage)->values(),
            $records->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return RecordResource::collection($paginator)
            ->additional(['meta' => [
                'searchMode' => $mode,
                'query' => $query,
                'order' => $order,
                'facets' => ['years' => $facetYears->map(fn ($y) => ['year' => (int) $y->year, 'count' => (int) $y->total])->values()],
            ]])
            ->response();
    }

    /**
     * Plain keyword search used when the NLP service is down: any word of the query in the title, abstract,
     * keywords or author name, best (most words matched) first.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: \Illuminate\Support\Collection}
     */
    private function keywordFallback(string $query, \Closure $base): array
    {
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn ($w) => mb_strlen($w) >= 3)->unique()->values();
        $like = fn (string $w) => '%'.str_replace(['%', '_'], ['\\%', '\\_'], $w).'%';

        $records = $base()->where(function ($q) use ($words, $like) {
            foreach ($words as $w) {
                $q->orWhere('title', 'like', $like($w))
                    ->orWhere('abstract', 'like', $like($w))
                    ->orWhereHas('keywords', fn ($k) => $k->where('word', 'like', $like($w)))
                    ->orWhereHas('author', fn ($a) => $a->where('name', 'like', $like($w)));
            }
        })->get()->each(function (Record $r) use ($words) {
            $haystack = [
                'title' => mb_strtolower($r->title), 'abstract' => mb_strtolower((string) $r->abstract),
                'keywords' => mb_strtolower($r->keywords->pluck('word')->implode(' ')), 'authors' => mb_strtolower((string) $r->author?->name),
            ];
            $matched = $words->filter(fn ($w) => collect($haystack)->contains(fn ($text) => str_contains($text, $w)));
            $r->match_score = $words->isEmpty() ? 0 : $matched->count() / $words->count();
            $sentence = collect(preg_split('/(?<=[.!?])\s+/u', (string) $r->abstract))
                ->first(fn ($s) => $matched->contains(fn ($w) => str_contains(mb_strtolower($s), $w)));
            $r->match = [
                'matchedIn' => collect($haystack)->filter(fn ($text) => $matched->contains(fn ($w) => str_contains($text, $w)))->keys()->all(),
                'snippet' => $sentence ? mb_strimwidth($sentence, 0, 260, '…') : null,
                'page' => null,
                'highlights' => $matched->values()->all(),
            ];
        })->sortByDesc(fn (Record $r) => [$r->match_score, $r->id])->values();

        $years = $records->whereNotNull('pub_year')->groupBy('pub_year')
            ->map(fn ($g, $y) => (object) ['year' => $y, 'total' => $g->count()])->sortByDesc('year')->values();

        return [$records, $years];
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
