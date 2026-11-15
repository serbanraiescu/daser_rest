<?php

use App\Http\Middleware\AuthenticateServiceReportApi;
use App\Http\Middleware\AuthenticateServiceGpt;
use App\Http\Middleware\RecordServiceGptChange;
use App\Modules\Service\Http\Controllers\ServiceGptCatalogController;
use App\Modules\Service\Http\Controllers\ServiceGptSchemaController;
use App\Modules\Service\Http\Controllers\ServiceReportApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/service/reports')
    ->middleware([AuthenticateServiceReportApi::class, 'throttle:30,1'])
    ->group(function () {
        Route::get('/daily', [ServiceReportApiController::class, 'daily'])->name('api.service.reports.daily');
        Route::get('/monthly', [ServiceReportApiController::class, 'monthly'])->name('api.service.reports.monthly');
    });

Route::prefix('v1/service/gpt')->name('api.service.gpt.')->middleware('throttle:60,1')->group(function () {
    Route::get('openapi.json', ServiceGptSchemaController::class)->name('schema');

    Route::middleware(AuthenticateServiceGpt::class.':reports.read')->group(function () {
        Route::get('reports/daily', [ServiceReportApiController::class, 'gptReport'])->defaults('period', 'daily')->name('reports.daily');
        Route::get('reports/monthly', [ServiceReportApiController::class, 'gptReport'])->defaults('period', 'monthly')->name('reports.monthly');
    });
    Route::controller(ServiceGptCatalogController::class)->group(function () {
        Route::middleware(AuthenticateServiceGpt::class.':catalog.read')->group(function () {
            Route::get('categories', 'categories')->name('categories.index');
            Route::get('items', 'items')->name('items.index');
        });
        Route::middleware([AuthenticateServiceGpt::class.':catalog.write', RecordServiceGptChange::class])->group(function () {
            Route::post('categories', 'storeCategory')->name('categories.create');
            Route::patch('categories/{category}', 'updateCategory')->whereNumber('category')->name('categories.update');
            Route::post('items', 'store')->name('items.create');
            Route::patch('items/{item}', 'update')->whereNumber('item')->name('items.update');
        });
    });
});
