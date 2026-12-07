<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OfflineCacheController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:30,1')
        ->name('api.v1.auth.login');

    Route::get('/students/offline-cache', [OfflineCacheController::class, 'students'])
        ->middleware('jwt.auth:petugas,admin')
        ->name('api.v1.students.offline-cache');
});
