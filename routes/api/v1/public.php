<?php

use App\Http\Controllers\v1\Article\PublishedArticleController;
use App\Http\Controllers\v1\ArticleCategory\ArticleCategoryController;
use App\Http\Controllers\v1\Calculator\CalculatorController;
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
    Route::get('articles', [PublishedArticleController::class, 'index'])->name('articles.index');
    Route::get('articles/{slug}', [PublishedArticleController::class, 'show'])->name('articles.show');
    Route::get('article-categories', [ArticleCategoryController::class, 'published'])->name('article-categories.index');
    Route::get('previews/{contentVersion}', [ContentVersionController::class, 'preview'])->name('previews.show')->middleware('signed:relative');
});

Route::prefix('tools')->name('tools.')->middleware('throttle:calculators')->group(function () {
    Route::get('/', [CalculatorController::class, 'options'])->name('options');
    Route::post('investment-projection', [CalculatorController::class, 'projectInvestment'])->name('investment-projection');
    Route::post('amortization', [CalculatorController::class, 'amortize'])->name('amortization');
});
