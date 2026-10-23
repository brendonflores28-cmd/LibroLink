<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AuthorsController;
use App\Http\Controllers\Api\V1\RecordController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserRecordsController;
use Illuminate\Support\Facades\Route;

// Public routes: no token needed
Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

// Protected routes: the auth:api middleware rejects requests without a valid token (401)
Route::middleware('auth:api')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    // GET /records (list), GET /records/{record} (one record) and POST /records (create) and DELETE /records/{record}
    Route::apiResource('records', RecordController::class)->only(['index', 'show', 'store', 'destroy']);
    // PUT replaces the whole record (our own method name: replace)
    Route::put('records/{record}', [RecordController::class, 'replace']);
    // PATCH updates only the fields that were sent
    Route::patch('records/{record}', [RecordController::class, 'update']);

    // Authors are read only: list and show
    Route::apiResource('authors', AuthorsController::class)->only(['index', 'show']);

    // Users (management): list, create, show and delete use the resource routes
    Route::apiResource('users', UserController::class)->except(['update']);
    Route::put('users/{user}', [UserController::class, 'replace']);
    Route::patch('users/{user}', [UserController::class, 'update']);

    // Records of one user: GET /users/{user}/records
    Route::apiResource('users.records', UserRecordsController::class)
        ->only(['index', 'store', 'destroy'])
        ->scoped(); // the record must belong to the user in the URL (otherwise 404)

    // PUT and PATCH use our own method names, so they are registered by hand
    Route::put('users/{user}/records/{record}', [UserRecordsController::class, 'replace'])
        ->scopeBindings();
    Route::patch('users/{user}/records/{record}', [UserRecordsController::class, 'update'])
        ->scopeBindings();
});
