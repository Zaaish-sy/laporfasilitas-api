<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\Admin\ModerationController;
use App\Http\Middleware\IdempotencyKeyMiddleware;
use App\Http\Middleware\UseSanctumGuard;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('/auth/register', [AuthController::class, 'register'])->name('auth.register');
        Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');
    });

    Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');

    // Fixed paths before /reports/{report} to avoid route-model binding collisions.
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/nearby', [ReportController::class, 'nearby'])->name('reports.nearby');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
    Route::get('/reports/{report}/status-history', [ReportController::class, 'statusHistory'])->name('reports.status-history');
    Route::get('/reports/{report}/ai-analysis', [ReportController::class, 'aiAnalysis'])
        ->middleware('auth:sanctum')->name('reports.ai-analysis');
    Route::get('/media/{media}', [MediaController::class, 'show'])->name('media.show');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me.show');
        Route::patch('/me', [AuthController::class, 'updateProfile'])->name('me.update');

        Route::post('/media', [MediaController::class, 'store'])
            ->middleware('throttle:uploads')->name('media.store');

        Route::get('/me/reports', [ReportController::class, 'myReports'])->name('reports.mine');
        Route::post('/reports', [ReportController::class, 'store'])
            ->middleware(['throttle:report-create', IdempotencyKeyMiddleware::class])
            ->name('reports.store');

        Route::post('/me/reports/{report}/resubmissions', [ReportController::class, 'resubmit'])
            ->middleware(['throttle:report-resubmit', IdempotencyKeyMiddleware::class])
            ->name('reports.resubmit');

        Route::prefix('admin')->name('admin.')->group(function (): void {
            Route::get('/reports/review-queue', [ModerationController::class, 'queue'])->name('reports.review-queue');
            Route::post('/reports/{report}/moderation', [ModerationController::class, 'store'])->name('reports.moderation');
        });
    });

        Route::middleware(UseSanctumGuard::class)->group(function (): void {
        Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/{report}/status-history', [ReportController::class, 'statusHistory'])->name('reports.status-history');
        Route::get('/media/{media}', [MediaController::class, 'show'])->name('media.show');
    });
});
