<?php

use App\Http\Controllers\v1\Article\PublishedArticleController;
use App\Http\Controllers\v1\ArticleCategory\ArticleCategoryController;
use App\Http\Controllers\v1\Calculator\CalculatorController;
use App\Http\Controllers\v1\ContactMessage\ContactMessageController;
use App\Http\Controllers\v1\Content\ContentVersionController;
use App\Http\Controllers\v1\Form\FormController;
use App\Http\Controllers\v1\Page\PublishedPageController;
use App\Http\Controllers\v1\Product\PublishedProductController;
use App\Http\Controllers\v1\SiteBlock\PublishedSiteBlockController;
use App\Http\Controllers\v1\WaitlistEntry\WaitlistEntryController;
use Illuminate\Support\Facades\Route;

/*
| Public website routes (no login): products, research/content, calculators, onboarding entry.
| /api/v1/...
*/

// Site blocks
Route::get('site-blocks', PublishedSiteBlockController::class)->name('site-blocks.index')->middleware(['throttle:api', 'cache.public']);

// Pages
Route::middleware(['throttle:api', 'cache.public'])->group(function () {
    Route::get('pages', [PublishedPageController::class, 'index'])->name('pages.index');
    Route::get('pages/{slug}', [PublishedPageController::class, 'show'])->name('pages.show');
});

// Products
Route::middleware(['throttle:api', 'cache.public'])->group(function () {
    Route::get('products', [PublishedProductController::class, 'index'])->name('products.index');
    Route::get('products/{slug}', [PublishedProductController::class, 'show'])->name('products.show');
});

// Articles and their categories
Route::middleware(['throttle:api', 'cache.public'])->group(function () {
    Route::get('articles', [PublishedArticleController::class, 'index'])->name('articles.index');
    Route::get('articles/{slug}', [PublishedArticleController::class, 'show'])->name('articles.show');
    Route::get('article-categories', [ArticleCategoryController::class, 'published'])->name('article-categories.index');
});

// Previews: not cached, because a preview shows a draft
Route::get('previews/{contentVersion}', [ContentVersionController::class, 'preview'])->name('previews.show')->middleware(['throttle:api', 'signed:relative']);

// Form options: not cached, because the consent text is a system setting
Route::get('forms', [FormController::class, 'options'])->name('forms.options')->middleware('throttle:api');

// Waitlist entries
Route::post('waitlist-entries', [WaitlistEntryController::class, 'store'])->name('waitlist-entries.store')->middleware('throttle:forms');

// Contact messages
Route::post('contact-messages', [ContactMessageController::class, 'store'])->name('contact-messages.store')->middleware('throttle:forms');

// Calculators
Route::prefix('tools')->name('tools.')->middleware('throttle:calculators')->group(function () {
    Route::get('/', [CalculatorController::class, 'options'])->name('options');
    Route::post('investment-projection', [CalculatorController::class, 'projectInvestment'])->name('investment-projection');
    Route::post('amortization', [CalculatorController::class, 'amortize'])->name('amortization');
});
