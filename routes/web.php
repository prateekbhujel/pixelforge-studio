<?php

declare(strict_types=1);

use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:auth.login')
        ->name('login.store');

    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:auth.login')
        ->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/', [StudioController::class, 'index'])->name('studio.index');

    Route::post('/generations', [GenerationController::class, 'store'])
        ->middleware('throttle:generations.store')
        ->name('generations.store');

    Route::get('/generations/{generation}', [GenerationController::class, 'show'])
        ->name('generations.show');

    Route::post('/generations/{generation}/retry', [GenerationController::class, 'retry'])
        ->middleware('throttle:generations.store')
        ->name('generations.retry');

    Route::post('/credits/top-up', [CreditController::class, 'store'])
        ->middleware('throttle:credits.top-up')
        ->name('credits.top-up');

    Route::middleware('admin')->group(function (): void {
        Route::get('/admin/reports', [AdminReportController::class, 'index'])->name('admin.reports.index');
    });
});
