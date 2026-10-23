<?php

use App\Http\Controllers\Api\V1\RecordController;
use Illuminate\Support\Facades\Route;

// apiResource creates the standard REST routes; only() keeps just the ones we need now.
// GET /api/v1/records -> RecordController@index
Route::apiResource('records', RecordController::class)->only(['index']);
