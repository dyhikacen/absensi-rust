<?php

use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\AttendanceSettingController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\SchoolClassController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Pondok\PermissionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    $user = $request->user();
    if ($user === null) {
        return redirect()->route('login');
    }

    return match ($user->role) {
        'admin' => redirect()->route('admin.dashboard'),
        'pengurus_pondok' => redirect()->route('pondok.izin.index'),
        default => redirect()->route('login'),
    };
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'role:admin'])
    ->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::get('/classes', [SchoolClassController::class, 'index'])->name('classes.index');
        Route::post('/classes', [SchoolClassController::class, 'store'])->name('classes.store');
        Route::put('/classes/{schoolClass}', [SchoolClassController::class, 'update'])->name('classes.update');
        Route::delete('/classes/{schoolClass}', [SchoolClassController::class, 'destroy'])->name('classes.destroy');

        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        Route::get('/students/create', [StudentController::class, 'create'])->name('students.create');
        Route::post('/students', [StudentController::class, 'store'])->name('students.store');
        Route::get('/students/import', [StudentController::class, 'importForm'])->name('students.import');
        Route::post('/students/import', [StudentController::class, 'importStore'])->name('students.import.store');
        Route::get('/students/import/template', [StudentController::class, 'importTemplate'])->name('students.import.template');
        Route::get('/students/print-cards', [StudentController::class, 'printCards'])->name('students.print-cards');
        Route::get('/students/{student}/edit', [StudentController::class, 'edit'])->name('students.edit');
        Route::put('/students/{student}', [StudentController::class, 'update'])->name('students.update');
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
        Route::patch('/students/{student}/suspend', [StudentController::class, 'toggleSuspension'])->name('students.suspend');
        Route::post('/students/{student}/reset-qr', [StudentController::class, 'resetQr'])->name('students.reset-qr');
        Route::post('/students/{student}/reset-parent-pin', [StudentController::class, 'resetParentPin'])->name('students.reset-parent-pin');
        Route::get('/students/{student}/card', [StudentController::class, 'card'])->name('students.card');
        Route::get('/students/{student}/statistik', [StudentController::class, 'stats'])->name('students.stats');

        Route::get('/settings', [AttendanceSettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [AttendanceSettingController::class, 'update'])->name('settings.update');

        Route::get('/attendances', [AttendanceController::class, 'index'])->name('attendances.index');
    });

Route::prefix('pondok')
    ->name('pondok.')
    ->middleware(['auth', 'role:pengurus_pondok'])
    ->group(function (): void {
        Route::get('/izin', [PermissionController::class, 'index'])->name('izin.index');
        Route::post('/izin', [PermissionController::class, 'store'])->name('izin.store');
    });
