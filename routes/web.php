<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\InstallerController;
use App\Http\Controllers\Api\Admin\ScanController;
use App\Http\Controllers\Api\ScriptController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallerDownloadController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/downloads/WinScan.ps1', [ScriptController::class, 'file'])->name('scanner.script-file');

// Public installers for everyone, the rest only for a logged-in admin (checked in the controller).
Route::get('/install-all', [InstallerDownloadController::class, 'bundle'])->name('installers.bundle');
Route::get('/install/{installer}', [InstallerDownloadController::class, 'launcher'])->name('installers.launcher');
Route::get('/install/{installer}/file', [InstallerDownloadController::class, 'file'])
    ->middleware('signed:relative')
    ->name('installers.file');

Route::get('/admin', [DashboardController::class, 'index'])->name('admin');
Route::post('/admin/login', [AuthController::class, 'login'])
    ->middleware(['guest', 'throttle:5,1'])
    ->name('admin.login');

Route::middleware('auth')->group(function () {
    Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');
    Route::get('/admin/computers/{computer}', [DashboardController::class, 'show'])->name('admin.computers.show');

    Route::resource('/admin/installers', InstallerController::class)
        ->except('show')
        ->names('admin.installers');

    // Session-cookie protected JSON endpoints for the admin panel.
    Route::prefix('api/admin')->name('api.admin.')->group(function () {
        Route::get('/scans', [ScanController::class, 'index'])->name('scans.index');
        Route::get('/scans/{computer}/history', [ScanController::class, 'history'])->name('scans.history');
    });
});
