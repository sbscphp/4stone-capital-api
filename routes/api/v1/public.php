<?php

use App\Http\Controllers\v1\Content\ContentVersionController;
use App\Http\Controllers\v1\Page\PublishedPageController;
use App\Http\Controllers\v1\Product\PublishedProductController;
use App\Http\Controllers\v1\SiteBlock\PublishedSiteBlockController;
use Illuminate\Support\Facades\Route;

/*
| Public website routes (no login): products, research/content, calculators, onboarding entry.
| /api/v1/...
*/

Route::middleware('throttle:api')->group(function () {
    Route::get('site-blocks', PublishedSiteBlockController::class)->name('site-blocks.index');
    Route::get('pages/{slug}', PublishedPageController::class)->name('pages.show');
    Route::get('products', [PublishedProductController::class, 'index'])->name('products.index');
    Route::get('products/{slug}', [PublishedProductController::class, 'show'])->name('products.show');
    Route::get('previews/{contentVersion}', [ContentVersionController::class, 'preview'])->name('previews.show')->middleware('signed:relative');
});
