<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LoginController;
use App\Http\Controllers\Admin\ReportDecisionController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Models\Report;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Moderation dashboard. Session login (cookie driver), CSRF on every form. Only accounts that
// may review reports (admin, volunteer) can sign in, and every page checks that again.
Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:auth')->name('login.store');
    });

    Route::middleware(['auth', 'can:review,' . Report::class])->group(function (): void {
        Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
        Route::get('/', [DashboardController::class, 'queue'])->name('queue');
        Route::get('/terbit', [DashboardController::class, 'published'])->name('published');
        Route::get('/disembunyikan', [DashboardController::class, 'hidden'])->name('hidden');
        Route::get('/reports/{report}', [DashboardController::class, 'show'])->name('reports.show');
        Route::post('/reports/{report}/moderation', [ReportDecisionController::class, 'store'])->name('reports.moderation');
        // Same controller as the API. Under the web guard it sees the signed-in moderator, which is
        // what lets an <img> tag load a photo without a bearer token.
        Route::get('/media/{media}', [MediaController::class, 'show'])->name('media.show');
    });
});
