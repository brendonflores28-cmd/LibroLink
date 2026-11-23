<?php

use App\Http\Controllers\Api\V1\AccessHoldController;
use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\KeywordController;
use App\Http\Controllers\Api\V1\RecordChatController;
use App\Http\Controllers\Api\V1\RecordFileController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\AuthorsController;
use App\Http\Controllers\Api\V1\RecordController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\UserRecordsController;
use Illuminate\Support\Facades\Route;

// Public routes: no token needed
Route::prefix('auth')->middleware('throttle:auth')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
});

// Protected routes: auth:sanctum accepts the cookie session of the React app or a Bearer token, and rejects everything else (401)
Route::middleware(['auth:sanctum', 'active', 'session.track', 'throttle:api'])->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('refresh', [AuthController::class, 'refresh']);
    });

    Route::get('reports/usage', [ActivityLogController::class, 'report'])->name('reports.usage');

    // Search, related records, citations
    Route::get('records/search', [RecordController::class, 'search'])->name('records.search');
    Route::get('records/trashed', [RecordController::class, 'trashed'])->name('records.trashed');
    Route::post('records/{id}/restore', [RecordController::class, 'restore'])->whereNumber('id')->name('records.restore');
    Route::get('records/{record}/related', [RecordController::class, 'related'])->name('records.related');
    Route::get('records/{record}/citations', [RecordController::class, 'citations'])->name('records.citations');

    // Full copy: upload (librarian), view, OCR text correction
    Route::post('records/{record}/file', [RecordFileController::class, 'store'])->middleware('throttle:uploads')->name('records.file.store');
    Route::get('records/{record}/file', [RecordFileController::class, 'show'])->name('records.file.show');
    Route::get('records/{record}/download', [RecordFileController::class, 'download'])->middleware('throttle:30,1')->name('records.download');
    Route::get('records/{record}/text', [RecordFileController::class, 'text'])->name('records.text.show');
    Route::put('records/{record}/text', [RecordFileController::class, 'updateText'])->name('records.text.update');

    // Ask the PDF
    Route::post('records/{record}/ask', [RecordChatController::class, 'ask'])->middleware('throttle:20,1')->name('records.ask');
    Route::get('records/{record}/chat', [RecordChatController::class, 'history'])->name('records.chat');
    Route::delete('records/{record}/chat', [RecordChatController::class, 'clear'])->name('records.chat.clear');
    Route::delete('records/{record}/chat/messages/{message}', [RecordChatController::class, 'destroyMessage'])->name('records.chat.message.destroy');
    Route::get('chats', [RecordChatController::class, 'sessions'])->name('chats.index');

    // Access holds
    Route::get('holds', [AccessHoldController::class, 'index'])->name('holds.index');
    Route::post('records/{record}/holds', [AccessHoldController::class, 'store'])->name('holds.store');
    Route::patch('holds/{hold}', [AccessHoldController::class, 'update'])->name('holds.update');

    // Keywords, sessions and audit trail
    Route::get('keywords', [KeywordController::class, 'index'])->name('keywords.index');
    Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
    Route::delete('sessions/others', [SessionController::class, 'destroyOthers'])->name('sessions.others');
    Route::delete('sessions/{session}', [SessionController::class, 'destroy'])->name('sessions.destroy');
    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
    Route::get('activity-logs/export', [ActivityLogController::class, 'export'])->middleware('throttle:10,1')->name('activity-logs.export');

    // Settings: read global + own, change global (staff), save own preferences (anyone)
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('settings/global', [SettingsController::class, 'updateGlobal'])->name('settings.global.update');
    Route::put('settings/me', [SettingsController::class, 'updateMe'])->name('settings.me.update');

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
