<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\ScanController;
use App\Http\Controllers\Api\ScriptController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('/downloads/WinScan.ps1', [ScriptController::class, 'file'])->name('scanner.script-file');

Route::get('/admin', [DashboardController::class, 'index'])->name('admin');
Route::post('/admin/login', [AuthController::class, 'login'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('admin.login');

Route::middleware('auth')->group(function () {
    Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');
    Route::get('/admin/computers/{computer}', [DashboardController::class, 'show'])->name('admin.computers.show');

    // Session-cookie protected JSON endpoints for the admin panel.
    Route::prefix('api/admin')->name('api.admin.')->group(function () {
        Route::get('/scans', [ScanController::class, 'index'])->name('scans.index');
        Route::get('/scans/{computer}/history', [ScanController::class, 'history'])->name('scans.history');
    });
});
