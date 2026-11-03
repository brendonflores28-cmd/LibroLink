<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Keyword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Keywords
 *
 * Keywords the NLP service extracted from the records.
 */
class KeywordController extends APIController
{
    /**
     * List keywords
     *
     * Most used keywords first. Optional ?q= prefix search and ?limit=.
     *
     * @queryParam q string Part of a keyword. Example: flood
     * @queryParam limit integer Maximum keywords (default 40). Example: 40
     */
    public function index(Request $request): JsonResponse
    {
        $limit = max(1, min(200, (int) $request->query('limit', 40)));

        $keywords = Keyword::withCount('records')
            ->when($request->filled('q'), fn ($q) => $q->where('word', 'like', '%'.$request->query('q').'%'))
            ->orderByDesc('records_count')
            ->orderBy('word')
            ->limit($limit)
            ->get()
            ->map(fn (Keyword $k) => ['word' => $k->word, 'records' => $k->records_count]);

        return $this->ok('Keywords', $keywords);
    }
}
