<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\RecordFilter;
use App\Http\Requests\Api\V1\ReplaceRecordRequest;
use App\Http\Requests\Api\V1\StoreRecordRequest;
use App\Http\Requests\Api\V1\UpdateRecordRequest;
use App\Http\Resources\V1\RecordResource;
use App\Models\Record;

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
     * Create a record
     *
     * Managers can assign any author. Regular users can only create records for themselves.
     */
    public function store(StoreRecordRequest $request)
    {
        // Ask RecordPolicy::store() (checks the ability stored in the token)
        if ($this->isAble('store', Record::class)) {
            return new RecordResource(
                Record::create($request->mappedAttributes())
            );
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

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to update that resource.');
    }
}
