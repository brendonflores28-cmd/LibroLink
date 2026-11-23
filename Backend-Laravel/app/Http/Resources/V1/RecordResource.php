<?php

namespace App\Http\Resources\V1;

use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Transforms a Record model into the JSON structure our API returns.
 */
class RecordResource extends JsonResource
{
    /**
     * Build the array that becomes the JSON response.
     */
    public function toArray(Request $request): array
    {
        return [
            // What kind of object this is
            'type' => 'record',
            'id' => $this->id,
            // The record's own fields, renamed to camelCase for the client
            'attributes' => [
                'title' => $this->title,
                // Shown on the detail page only: hidden on the list endpoints
                'abstract' => $this->when(
                    ! $request->routeIs(['records.index', 'users.records.index', 'records.search']),
                    $this->abstract
                ),
                'summary' => $this->when(
                    ! $request->routeIs(['records.index', 'users.records.index', 'records.search']),
                    $this->summary
                ),
                'status' => $this->status,
                'hasFullCopy' => $this->hasFullCopy(),
                // May the current user download this record's full copy? True only when
                // downloads are enabled globally and this user may open the full copy.
                'canDownload' => Setting::allowDownload() && $this->fullCopyVisibleTo($request->user()),
                'indexStatus' => $this->index_status,
                'pubYear' => $this->pub_year,
                // Why a search result matched: {matchedIn, snippet, page, highlights}
                'match' => $this->when(isset($this->match), fn () => $this->match),
                'matchScore' => $this->when(isset($this->match_score), fn () => round($this->match_score, 4)),
                'createdAt' => $this->created_at,
                'deletedAt' => $this->deleted_at,
                'updatedAt' => $this->updated_at,
            ],
            // Related objects: for now only the id of the author
            'relationships' => [
                'author' => [
                    'data' => [
                        'type' => 'user',
                        'id' => $this->user_id,
                    ],
                    // Link to the author's own endpoint
                    'links' => [
                        'self' => route('authors.show', ['author' => $this->user_id]),
                    ],
                ],
            ],
            // The author object, present only when requested with ?include=author
            'includes' => new UserResource($this->whenLoaded('author')),
            'keywords' => $this->whenLoaded('keywords', fn () => $this->keywords->pluck('word')),
            // Link to this record
            'links' => [
                'self' => route('records.show', ['record' => $this->id]),
            ],
        ];
    }
}
