<?php

use App\Http\Controllers\CatalogIntegrationController;
use App\Http\Middleware\AuthenticateCatalogIntegration;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/integration')->name('integration.')->middleware(['throttle:60,1', AuthenticateCatalogIntegration::class])
    ->controller(CatalogIntegrationController::class)->group(function (): void {
        Route::get('products', 'products')->name('products');
        Route::get('outlets', 'outlets')->name('outlets');
        Route::get('outlets/{outlet}/stock', 'stock')->where('outlet', '[1-9][0-9]{0,17}')->name('stock');
    });
