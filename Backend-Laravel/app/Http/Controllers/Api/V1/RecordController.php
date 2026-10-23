<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\RecordResource;
use App\Models\Record;

class RecordController extends Controller
{
    /**
     * GET /api/v1/records
     * Returns a paginated list (15 per page). Each record is transformed by RecordResource.
     */
    public function index()
    {
        return RecordResource::collection(Record::paginate());
    }

    /**
     * GET /api/v1/records/{record}
     * Returns one record. Laravel loads it from the URL (route model binding)
     * and answers 404 by itself when it does not exist.
     */
    public function show(Record $record)
    {
        return new RecordResource($record);
    }
}
