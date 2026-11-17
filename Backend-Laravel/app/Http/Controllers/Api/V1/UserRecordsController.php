<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\RecordFilter;
use App\Http\Resources\V1\RecordResource;
use App\Jobs\IndexRecord;
use App\Models\Record;
use App\Services\NlpClient;
use App\Models\User;
use App\Http\Requests\Api\V1\ReplaceRecordRequest;
use App\Http\Requests\Api\V1\StoreRecordRequest;
use App\Http\Requests\Api\V1\UpdateRecordRequest;

/**
 * @group User Records
 *
 * Records that belong to one user: /api/v1/users/{user}/records
 */
class UserRecordsController extends APIController
{
    /**
     * GET /api/v1/users/{user}/records
     * Lists only this user's records. All RecordFilter parameters work here too.
     */
    public function index(User $user, RecordFilter $filters)
    {
        return RecordResource::collection(
            Record::where('user_id', $user->id)->filter($filters)->paginate()
        );
    }

    /**
     * POST /api/v1/users/{user}/records
     * Creates a record for the user named in the URL.
     */
    public function store(StoreRecordRequest $request, User $user)
    {
        if ($this->isAble('store', Record::class)) {
            // ['user' => 'user_id'] turns the id taken from the URL into the user_id column
            $record = Record::create($request->mappedAttributes(['user' => 'user_id']) + ['status' => Record::PUBLISHED]);
            IndexRecord::dispatch($record->id); // searchable right away

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to create that resource.');
    }

    /**
     * PUT /api/v1/users/{user}/records/{record}
     * Replaces the whole record (managers only).
     */
    public function replace(ReplaceRecordRequest $request, User $user, Record $record)
    {
        if ($this->isAble('replace', $record)) {
            $record->update($request->mappedAttributes());

            if ($record->wasChanged(['title', 'abstract'])) {
                IndexRecord::dispatch($record->id);
            }

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to replace that resource.');
    }

    /**
     * PATCH /api/v1/users/{user}/records/{record}
     * Updates only the fields that were sent.
     */
    public function update(UpdateRecordRequest $request, User $user, Record $record)
    {
        if ($this->isAble('update', $record)) {
            $record->update($request->mappedAttributes());

            if ($record->wasChanged(['title', 'abstract'])) {
                IndexRecord::dispatch($record->id);
            }

            return new RecordResource($record);
        }

        return $this->notAuthorized('You are not authorized to update that resource.');
    }

    /**
     * DELETE /api/v1/users/{user}/records/{record}
     * Deletes the record. The scoped binding returns 404 if it is not this user's record.
     */
    public function destroy(User $user, Record $record)
    {
        if ($this->isAble('delete', $record)) {
            app(NlpClient::class)->forget($record->id);
            $record->delete();

            return $this->ok('Record successfully deleted');
        }

        return $this->notAuthorized('You are not authorized to delete that resource.');
    }
}
