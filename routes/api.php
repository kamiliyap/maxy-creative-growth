<?php

use App\Http\Controllers\Api\AiAnalysisController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\ImportLogController;
use App\Http\Controllers\Api\InstagramController;
use App\Http\Controllers\Api\SocialMediaAccountController;
use App\Http\Middleware\LocalAnalyticsAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(LocalAnalyticsAccess::class)->name('analytics.')->group(function (): void {
    Route::get('accounts', [SocialMediaAccountController::class, 'index'])->name('accounts');
    Route::get('import-logs', [ImportLogController::class, 'index'])->name('logs');

    Route::prefix('analytics')->controller(AnalyticsController::class)->group(function (): void {
        Route::get('summary', 'summary')->name('summary');
        Route::get('daily', 'daily')->name('daily');
        Route::get('monthly', 'monthly')->name('monthly');
        Route::get('growth', 'growth')->name('growth');
        Route::get('anomalies', 'anomalies')->name('anomalies');
        Route::get('comparison', 'comparison')->name('comparison');
    });
});

Route::middleware([LocalAnalyticsAccess::class, 'throttle:120,1'])->group(function (): void {
    Route::prefix('instagram')->name('instagram.api.')->group(function (): void {
        Route::post('analyze', [InstagramController::class, 'analyze'])->middleware(['web', 'throttle:3,1,instagram-analyze'])->name('analyze');
        Route::get('analyses/{id}', [AiAnalysisController::class, 'show'])->whereNumber('id')->name('analysis');
        Route::controller(InstagramController::class)->group(function (): void {
            Route::get('accounts', 'accounts')->name('accounts');
            Route::get('accounts/{id}', 'show')->whereNumber('id')->name('accounts.show');
            Route::get('accounts/{id}/posts', 'posts')->whereNumber('id')->name('accounts.posts');
            Route::get('accounts/{id}/analytics', 'analytics')->whereNumber('id')->name('accounts.analytics');
            Route::get('accounts/{id}/reports', 'reports')->whereNumber('id')->name('accounts.reports');
        });
    });
    Route::get('ai-analysis/{id}', [AiAnalysisController::class, 'show'])->whereNumber('id');
});
