<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OfflineCacheController;
use App\Http\Controllers\Api\ParentPortalController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:30,1')
        ->name('api.v1.auth.login');

    Route::get('/students/offline-cache', [OfflineCacheController::class, 'students'])
        ->middleware('jwt.auth:petugas,admin')
        ->name('api.v1.students.offline-cache');

    Route::prefix('parent')->name('api.v1.parent.')->group(function (): void {
        Route::post('/login', [ParentPortalController::class, 'login'])
            ->middleware('throttle:20,1')
            ->name('login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::get('/dashboard', [ParentPortalController::class, 'dashboard'])->name('dashboard');
            Route::post('/logout', [ParentPortalController::class, 'logout'])->name('logout');
        });
    });
});
