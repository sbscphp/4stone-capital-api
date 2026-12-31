<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\v1\Admin\AdminController;
use App\Http\Controllers\v1\Admin\AdminInvitationController;
use App\Http\Controllers\v1\Article\ArticleController;
use App\Http\Controllers\v1\ArticleCategory\ArticleCategoryController;
use App\Http\Controllers\v1\AuditLog\AuditLogController;
use App\Http\Controllers\v1\Auth\PasswordController;
use App\Http\Controllers\v1\ContactMessage\ContactMessageController;
use App\Http\Controllers\v1\Content\ContentPublicationController;
use App\Http\Controllers\v1\Content\ContentVersionController;
use App\Http\Controllers\v1\Media\MediaController;
use App\Http\Controllers\v1\Notification\NotificationController;
use App\Http\Controllers\v1\Page\PageController;
use App\Http\Controllers\v1\Product\ProductController;
use App\Http\Controllers\v1\Product\ProductLaunchController;
use App\Http\Controllers\v1\Profile\ProfileController;
use App\Http\Controllers\v1\Role\PermissionController;
use App\Http\Controllers\v1\Role\RoleController;
use App\Http\Controllers\v1\SectionType\SectionTypeController;
use App\Http\Controllers\v1\Setting\SettingController;
use App\Http\Controllers\v1\SiteBlock\SiteBlockController;
use App\Http\Controllers\v1\SystemSetting\SystemSettingController;
use App\Http\Controllers\v1\WaitlistEntry\WaitlistEntryController;
use Illuminate\Support\Facades\Route;

/*
| Back office. Put a `permission:{resource}.{action}` middleware (from PermissionEnum) on every
| route; policies add the per-record rules.
| /api/v1/admin/...
*/

Route::prefix('admin')->name('admin.')
    ->middleware(['auth:sanctum', 'user.type:admin', 'mfa.verified'])
    ->group(function () {
        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update')->middleware('throttle:api');
        Route::get('settings', [SettingController::class, 'show'])->name('settings.show');
        Route::patch('settings', [SettingController::class, 'update'])->name('settings.update')->middleware('throttle:auth');
        Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update')->middleware('throttle:auth');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read')->whereUuid('notification');

        // Files for any use; MediaPolicy decides who may see and change each one.
        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::post('media', [MediaController::class, 'store'])->name('media.store')->middleware('throttle:api');
        Route::get('media/{media}', [MediaController::class, 'show'])->name('media.show');
        Route::patch('media/{media}', [MediaController::class, 'update'])->name('media.update');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
        Route::post('media/{media}/download-link', [MediaController::class, 'downloadLink'])->name('media.download-link');

        Route::middleware('permission:'.PermissionEnum::ADMINS_VIEW->value)->group(function () {
            Route::get('users', [AdminController::class, 'index'])->name('admins.index');
            Route::get('users/{admin}', [AdminController::class, 'show'])->name('admins.show');
        });
        Route::post('users', [AdminController::class, 'store'])->name('admins.store')->middleware('permission:'.PermissionEnum::ADMINS_CREATE->value);
        Route::middleware('permission:'.PermissionEnum::ADMINS_UPDATE->value)->group(function () {
            Route::patch('users/{admin}', [AdminController::class, 'update'])->name('admins.update');
            Route::post('users/{admin}/toggle-status', [AdminController::class, 'toggleStatus'])->name('admins.toggle-status');
            Route::post('users/{admin}/resend-invitation', [AdminInvitationController::class, 'resend'])->name('admins.resend-invitation')->middleware('throttle:auth');
        });

        Route::middleware('permission:'.PermissionEnum::ROLES_VIEW->value)->group(function () {
            Route::get('permissions', [PermissionController::class, 'index'])->name('permissions.index');
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('roles/{role}', [RoleController::class, 'show'])->name('roles.show');
        });
        Route::middleware('permission:'.PermissionEnum::ROLES_MANAGE->value)->group(function () {
            Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
            Route::patch('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
            Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
        });

        Route::middleware('permission:'.PermissionEnum::AUDIT_LOGS_VIEW->value)->group(function () {
            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
            Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');
        });

        Route::get('system-settings', [SystemSettingController::class, 'index'])->name('system-settings.index')->middleware('permission:'.PermissionEnum::SETTINGS_VIEW->value);
        Route::patch('system-settings', [SystemSettingController::class, 'update'])->name('system-settings.update')->middleware('permission:'.PermissionEnum::SETTINGS_MANAGE->value);

        Route::middleware('permission:'.PermissionEnum::CONTENT_VIEW->value)->group(function () {
            Route::get('section-types', [SectionTypeController::class, 'index'])->name('section-types.index');
            Route::get('section-types/{sectionType}', [SectionTypeController::class, 'show'])->name('section-types.show');
            Route::get('pages', [PageController::class, 'index'])->name('pages.index');
            Route::get('pages/{page}', [PageController::class, 'show'])->name('pages.show');
            Route::get('pages/{page}/versions', [PageController::class, 'versions'])->name('pages.versions');
            Route::get('articles', [ArticleController::class, 'index'])->name('articles.index');
            Route::get('articles/{article}', [ArticleController::class, 'show'])->name('articles.show');
            Route::get('articles/{article}/versions', [ArticleController::class, 'versions'])->name('articles.versions');
            Route::get('article-categories', [ArticleCategoryController::class, 'index'])->name('article-categories.index');
            Route::get('site-blocks', [SiteBlockController::class, 'index'])->name('site-blocks.index');
            Route::get('site-blocks/{siteBlock}', [SiteBlockController::class, 'show'])->name('site-blocks.show');
            Route::get('site-blocks/{siteBlock}/versions', [SiteBlockController::class, 'versions'])->name('site-blocks.versions');
        });
        Route::middleware('permission:'.PermissionEnum::CONTENT_MANAGE->value)->group(function () {
            Route::post('pages', [PageController::class, 'store'])->name('pages.store');
            Route::patch('pages/{page}', [PageController::class, 'update'])->name('pages.update');
            Route::delete('pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');
            Route::post('articles', [ArticleController::class, 'store'])->name('articles.store');
            Route::patch('articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
            Route::delete('articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');
            Route::post('article-categories', [ArticleCategoryController::class, 'store'])->name('article-categories.store');
            Route::patch('article-categories/{articleCategory}', [ArticleCategoryController::class, 'update'])->name('article-categories.update');
            Route::delete('article-categories/{articleCategory}', [ArticleCategoryController::class, 'destroy'])->name('article-categories.destroy');
            Route::post('site-blocks', [SiteBlockController::class, 'store'])->name('site-blocks.store');
            Route::patch('site-blocks/{siteBlock}', [SiteBlockController::class, 'update'])->name('site-blocks.update');
            Route::delete('site-blocks/{siteBlock}', [SiteBlockController::class, 'destroy'])->name('site-blocks.destroy');
        });

        Route::middleware('permission:'.PermissionEnum::SECTION_TYPES_MANAGE->value)->group(function () {
            Route::post('section-types', [SectionTypeController::class, 'store'])->name('section-types.store');
            Route::patch('section-types/{sectionType}', [SectionTypeController::class, 'update'])->name('section-types.update');
            Route::delete('section-types/{sectionType}', [SectionTypeController::class, 'destroy'])->name('section-types.destroy');
        });

        Route::middleware('permission:'.PermissionEnum::PRODUCTS_VIEW->value.'|'.PermissionEnum::PRODUCTS_LAUNCH->value)->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
            Route::get('products/{product}/versions', [ProductController::class, 'versions'])->name('products.versions');
        });
        Route::middleware('permission:'.PermissionEnum::PRODUCTS_MANAGE->value)->group(function () {
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::patch('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        });
        Route::middleware('permission:'.PermissionEnum::PRODUCTS_LAUNCH->value)->group(function () {
            Route::post('products/{product}/approve', [ProductLaunchController::class, 'approve'])->name('products.approve');
            Route::post('products/{product}/open', [ProductLaunchController::class, 'open'])->name('products.open');
            Route::post('products/{product}/close', [ProductLaunchController::class, 'close'])->name('products.close');
        });

        Route::middleware('permission:'.PermissionEnum::WAITLIST_ENTRIES_VIEW->value)->get('waitlist-entries', [WaitlistEntryController::class, 'index'])->name('waitlist-entries.index');
        Route::middleware('permission:'.PermissionEnum::WAITLIST_ENTRIES_MANAGE->value)->group(function () {
            Route::get('waitlist-entries/export', [WaitlistEntryController::class, 'export'])->name('waitlist-entries.export');
            Route::delete('waitlist-entries/{waitlistEntry}', [WaitlistEntryController::class, 'destroy'])->name('waitlist-entries.destroy');
        });

        // The export comes before {contactMessage}, which would match it.
        Route::middleware('permission:'.PermissionEnum::CONTACT_MESSAGES_MANAGE->value)->group(function () {
            Route::get('contact-messages/export', [ContactMessageController::class, 'export'])->name('contact-messages.export');
            Route::patch('contact-messages/{contactMessage}', [ContactMessageController::class, 'update'])->name('contact-messages.update');
            Route::delete('contact-messages/{contactMessage}', [ContactMessageController::class, 'destroy'])->name('contact-messages.destroy');
        });
        Route::middleware('permission:'.PermissionEnum::CONTACT_MESSAGES_VIEW->value)->group(function () {
            Route::get('contact-messages', [ContactMessageController::class, 'index'])->name('contact-messages.index');
            Route::get('contact-messages/{contactMessage}', [ContactMessageController::class, 'show'])->name('contact-messages.show');
        });

        // Versions of pages and products alike: ContentVersionPolicy checks the permission of the type.
        Route::prefix('content-versions/{contentVersion}')->name('content-versions.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::CONTENT_VIEW->value.'|'.PermissionEnum::PRODUCTS_VIEW->value)->group(function () {
                Route::get('/', [ContentVersionController::class, 'show'])->name('show');
                Route::post('preview-link', [ContentVersionController::class, 'previewLink'])->name('preview-link');
            });
            Route::middleware('permission:'.PermissionEnum::CONTENT_MANAGE->value.'|'.PermissionEnum::PRODUCTS_MANAGE->value)->group(function () {
                Route::delete('/', [ContentVersionController::class, 'destroy'])->name('destroy');
                Route::post('restore', [ContentVersionController::class, 'restore'])->name('restore');
                Route::post('submit', [ContentPublicationController::class, 'submit'])->name('submit');
                Route::post('withdraw', [ContentPublicationController::class, 'withdraw'])->name('withdraw');
            });
            Route::middleware('permission:'.PermissionEnum::CONTENT_PUBLISH->value)->group(function () {
                Route::post('request-changes', [ContentPublicationController::class, 'requestChanges'])->name('request-changes');
                Route::post('publish', [ContentPublicationController::class, 'publish'])->name('publish');
                Route::post('unpublish', [ContentPublicationController::class, 'unpublish'])->name('unpublish');
            });
        });
    });
