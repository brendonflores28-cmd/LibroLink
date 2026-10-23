<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Record;

class RecordController extends Controller
{
    /**
     * GET /api/v1/records
     * Returns every record (pagination and filters come in later steps).
     */
    public function index()
    {
        return Record::all();
    }
}
