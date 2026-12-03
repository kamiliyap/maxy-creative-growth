<?php

use App\Http\Controllers\InstagramAnalyzerController;
use App\Http\Middleware\LocalAnalyticsAccess;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::view('/dashboard', 'dashboard.index')->name('dashboard');
Route::view('/analytics/daily', 'analytics.daily')->name('dashboard.daily');
Route::view('/analytics/monthly', 'analytics.monthly')->name('dashboard.monthly');
Route::view('/analytics/growth', 'analytics.growth')->name('dashboard.growth');
Route::view('/analytics/anomalies', 'analytics.anomalies')->name('dashboard.anomalies');
Route::view('/import-history', 'imports.index')->name('dashboard.imports');

Route::middleware(LocalAnalyticsAccess::class)->prefix('instagram')->name('instagram.')->controller(InstagramAnalyzerController::class)->group(function (): void {
    Route::get('analyzer', 'analyzer')->name('analyzer');
    Route::get('analytics', 'analytics')->name('analytics');
    Route::get('reports', 'reports')->name('reports');
    Route::get('reports/{id}', 'reports')->whereNumber('id')->name('reports.show');
});
