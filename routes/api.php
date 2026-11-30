<?php

use App\Http\Controllers\Api\ScanSessionController;
use App\Http\Controllers\Api\ScanUploadController;
use App\Http\Controllers\Api\ScriptController;
use Illuminate\Support\Facades\Route;

Route::name('api.')->group(function () {
    Route::post('/session', [ScanSessionController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('session');

    Route::get('/script/{scanSession}', [ScriptController::class, 'launcher'])
        ->whereUuid('scanSession')
        ->name('script');

    Route::post('/upload', ScanUploadController::class)
        ->middleware('throttle:30,1')
        ->name('upload');

    Route::get('/status/{scanSession}', [ScanSessionController::class, 'show'])
        ->whereUuid('scanSession')
        ->name('status');
});
