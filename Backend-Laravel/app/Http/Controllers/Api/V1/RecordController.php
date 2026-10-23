<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\RecordResource;
use App\Models\Record;

class RecordController extends APIController
{
    /**
     * GET /api/v1/records
     * Returns a paginated list (15 per page). Each record is transformed by RecordResource.
     */
    public function index()
    {
        // ?include=author: eager load the authors in one extra query
        if ($this->include('author')) {
            return RecordResource::collection(Record::with('author')->paginate());
        }

        return RecordResource::collection(Record::paginate());
    }

    /**
     * GET /api/v1/records/{record}
     * Returns one record. Laravel loads it from the URL (route model binding)
     * and answers 404 by itself when it does not exist.
     */
    public function show(Record $record)
    {
        // ?include=author: load the author of this record
        if ($this->include('author')) {
            return new RecordResource($record->load('author'));
        }

        return new RecordResource($record);
    }
}
