<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\UserResource;
use App\Models\User;

/**
 * Read-only view of the users who have written records (the "authors").
 */
class AuthorsController extends APIController
{
    /**
     * GET /api/v1/authors
     * Lists only users who own at least one record, 15 per page.
     */
    public function index()
    {
        // ?include=records: load each author's records in one extra query
        if ($this->include('records')) {
            return UserResource::collection(User::has('records')->with('records')->paginate());
        }

        return UserResource::collection(User::has('records')->paginate());
    }

    /**
     * GET /api/v1/authors/{author}
     * Returns one author (route model binding loads the User).
     */
    public function show(User $author)
    {
        // ?include=records: load this author's records
        if ($this->include('records')) {
            return new UserResource($author->load('records'));
        }

        return new UserResource($author);
    }
}
