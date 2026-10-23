<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\RecordFilter;
use App\Http\Requests\Api\V1\ReplaceRecordRequest;
use App\Http\Requests\Api\V1\StoreRecordRequest;
use App\Http\Requests\Api\V1\UpdateRecordRequest;
use App\Http\Resources\V1\RecordResource;
use App\Models\Record;

class RecordController extends APIController
{
    /**
     * GET /api/v1/records
     * Returns a paginated list (15 per page). Each record is transformed by RecordResource.
     */
    public function index(RecordFilter $filters)
    {
        // Apply the filters from the URL (?status=A, ?title=*x*, ?include=author ...)
        return RecordResource::collection(
            Record::filter($filters)->paginate()
        );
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

    /**
     * POST /api/v1/records
     * Validates the body with StoreRecordRequest, then creates the record.
     * Laravel answers 201 Created automatically for a newly created resource.
     */
    public function store(StoreRecordRequest $request)
    {
        // mappedAttributes() converts the nested JSON into database columns
        return new RecordResource(
            Record::create($request->mappedAttributes())
        );
    }

    /**
     * DELETE /api/v1/records/{record}
     * Deletes the record. A missing record never reaches this method: Laravel answers 404.
     */
    public function destroy(Record $record)
    {
        $record->delete();

        return $this->ok('Record successfully deleted');
    }

    /**
     * PUT /api/v1/records/{record}
     * Replaces the whole record: every field must be sent (see ReplaceRecordRequest).
     */
    public function replace(ReplaceRecordRequest $request, Record $record)
    {
        $record->update($request->mappedAttributes());

        return new RecordResource($record);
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

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to update that resource.');
    }
}
