<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Filters\V1\RecordFilter;
use App\Http\Resources\V1\RecordResource;
use App\Models\Record;
use App\Models\User;

/**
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
}
