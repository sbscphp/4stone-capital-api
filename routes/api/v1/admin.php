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
        // Own profile
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->name('show');
            Route::patch('/', [ProfileController::class, 'update'])->name('update')->middleware('throttle:api');
        });

        // Own settings and password
        Route::prefix('settings')->group(function () {
            Route::get('/', [SettingController::class, 'show'])->name('settings.show');
            Route::patch('/', [SettingController::class, 'update'])->name('settings.update')->middleware('throttle:auth');
            Route::put('password', [PasswordController::class, 'update'])->name('password.update')->middleware('throttle:auth');
        });

        // Notifications
        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::post('read-all', [NotificationController::class, 'readAll'])->name('read-all');
            Route::post('{notification}/read', [NotificationController::class, 'read'])->name('read')->whereUuid('notification');
        });

        // Media: files for any use; MediaPolicy decides who may see and change each one
        Route::prefix('media')->name('media.')->group(function () {
            Route::get('/', [MediaController::class, 'index'])->name('index');
            Route::post('/', [MediaController::class, 'store'])->name('store')->middleware('throttle:api');
            Route::get('{media}', [MediaController::class, 'show'])->name('show');
            Route::patch('{media}', [MediaController::class, 'update'])->name('update');
            Route::delete('{media}', [MediaController::class, 'destroy'])->name('destroy');
            Route::post('{media}/download-link', [MediaController::class, 'downloadLink'])->name('download-link');
        });

        // Staff users and invitations
        Route::prefix('users')->name('admins.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::ADMINS_VIEW->value)->group(function () {
                Route::get('/', [AdminController::class, 'index'])->name('index');
                Route::get('{admin}', [AdminController::class, 'show'])->name('show');
            });

            Route::post('/', [AdminController::class, 'store'])->name('store')->middleware('permission:'.PermissionEnum::ADMINS_CREATE->value);

            Route::middleware('permission:'.PermissionEnum::ADMINS_UPDATE->value)->group(function () {
                Route::patch('{admin}', [AdminController::class, 'update'])->name('update');
                Route::post('{admin}/toggle-status', [AdminController::class, 'toggleStatus'])->name('toggle-status');
                Route::post('{admin}/resend-invitation', [AdminInvitationController::class, 'resend'])->name('resend-invitation')->middleware('throttle:auth');
            });
        });

        // Roles
        Route::prefix('roles')->name('roles.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::ROLES_VIEW->value)->group(function () {
                Route::get('/', [RoleController::class, 'index'])->name('index');
                Route::get('{role}', [RoleController::class, 'show'])->name('show');
            });

            Route::middleware('permission:'.PermissionEnum::ROLES_MANAGE->value)->group(function () {
                Route::post('/', [RoleController::class, 'store'])->name('store');
                Route::patch('{role}', [RoleController::class, 'update'])->name('update');
                Route::delete('{role}', [RoleController::class, 'destroy'])->name('destroy');
            });
        });

        // Permissions
        Route::prefix('permissions')->name('permissions.')->group(function () {
            Route::get('/', [PermissionController::class, 'index'])->name('index')->middleware('permission:'.PermissionEnum::ROLES_VIEW->value);
        });

        // Audit logs
        Route::prefix('audit-logs')->name('audit-logs.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::AUDIT_LOGS_VIEW->value)->group(function () {
                Route::get('/', [AuditLogController::class, 'index'])->name('index');
                Route::get('{auditLog}', [AuditLogController::class, 'show'])->name('show');
            });
        });

        // System settings
        Route::prefix('system-settings')->name('system-settings.')->group(function () {
            Route::get('/', [SystemSettingController::class, 'index'])->name('index')->middleware('permission:'.PermissionEnum::SETTINGS_VIEW->value);
            Route::patch('/', [SystemSettingController::class, 'update'])->name('update')->middleware('permission:'.PermissionEnum::SETTINGS_MANAGE->value);
        });

        // Section types
        Route::prefix('section-types')->name('section-types.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::CONTENT_VIEW->value)->group(function () {
                Route::get('/', [SectionTypeController::class, 'index'])->name('index');
                Route::get('{sectionType}', [SectionTypeController::class, 'show'])->name('show');
            });

            Route::middleware('permission:'.PermissionEnum::SECTION_TYPES_MANAGE->value)->group(function () {
                Route::post('/', [SectionTypeController::class, 'store'])->name('store');
                Route::patch('{sectionType}', [SectionTypeController::class, 'update'])->name('update');
                Route::delete('{sectionType}', [SectionTypeController::class, 'destroy'])->name('destroy');
            });
        });

        // Pages
        Route::prefix('pages')->name('pages.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::CONTENT_VIEW->value)->group(function () {
                Route::get('/', [PageController::class, 'index'])->name('index');
                Route::get('{page}', [PageController::class, 'show'])->name('show');
                Route::get('{page}/versions', [PageController::class, 'versions'])->name('versions');
            });

            Route::middleware('permission:'.PermissionEnum::CONTENT_MANAGE->value)->group(function () {
                Route::post('/', [PageController::class, 'store'])->name('store');
                Route::patch('{page}', [PageController::class, 'update'])->name('update');
                Route::delete('{page}', [PageController::class, 'destroy'])->name('destroy');
            });
        });

        // Articles
        Route::prefix('articles')->name('articles.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::CONTENT_VIEW->value)->group(function () {
                Route::get('/', [ArticleController::class, 'index'])->name('index');
                Route::get('{article}', [ArticleController::class, 'show'])->name('show');
                Route::get('{article}/versions', [ArticleController::class, 'versions'])->name('versions');
            });

            Route::middleware('permission:'.PermissionEnum::CONTENT_MANAGE->value)->group(function () {
                Route::post('/', [ArticleController::class, 'store'])->name('store');
                Route::patch('{article}', [ArticleController::class, 'update'])->name('update');
                Route::delete('{article}', [ArticleController::class, 'destroy'])->name('destroy');
            });
        });

        // Article categories
        Route::prefix('article-categories')->name('article-categories.')->group(function () {
            Route::get('/', [ArticleCategoryController::class, 'index'])->name('index')->middleware('permission:'.PermissionEnum::CONTENT_VIEW->value);

            Route::middleware('permission:'.PermissionEnum::CONTENT_MANAGE->value)->group(function () {
                Route::post('/', [ArticleCategoryController::class, 'store'])->name('store');
                Route::patch('{articleCategory}', [ArticleCategoryController::class, 'update'])->name('update');
                Route::delete('{articleCategory}', [ArticleCategoryController::class, 'destroy'])->name('destroy');
            });
        });

        // Site blocks
        Route::prefix('site-blocks')->name('site-blocks.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::CONTENT_VIEW->value)->group(function () {
                Route::get('/', [SiteBlockController::class, 'index'])->name('index');
                Route::get('{siteBlock}', [SiteBlockController::class, 'show'])->name('show');
                Route::get('{siteBlock}/versions', [SiteBlockController::class, 'versions'])->name('versions');
            });

            Route::middleware('permission:'.PermissionEnum::CONTENT_MANAGE->value)->group(function () {
                Route::post('/', [SiteBlockController::class, 'store'])->name('store');
                Route::patch('{siteBlock}', [SiteBlockController::class, 'update'])->name('update');
                Route::delete('{siteBlock}', [SiteBlockController::class, 'destroy'])->name('destroy');
            });
        });

        // Products and launches
        Route::prefix('products')->name('products.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::PRODUCTS_VIEW->value.'|'.PermissionEnum::PRODUCTS_LAUNCH->value)->group(function () {
                Route::get('/', [ProductController::class, 'index'])->name('index');
                Route::get('{product}', [ProductController::class, 'show'])->name('show');
                Route::get('{product}/versions', [ProductController::class, 'versions'])->name('versions');
            });

            Route::middleware('permission:'.PermissionEnum::PRODUCTS_MANAGE->value)->group(function () {
                Route::post('/', [ProductController::class, 'store'])->name('store');
                Route::patch('{product}', [ProductController::class, 'update'])->name('update');
                Route::delete('{product}', [ProductController::class, 'destroy'])->name('destroy');
            });

            Route::middleware('permission:'.PermissionEnum::PRODUCTS_LAUNCH->value)->group(function () {
                Route::post('{product}/approve', [ProductLaunchController::class, 'approve'])->name('approve');
                Route::post('{product}/open', [ProductLaunchController::class, 'open'])->name('open');
                Route::post('{product}/close', [ProductLaunchController::class, 'close'])->name('close');
            });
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

        // Waitlist entries
        Route::prefix('waitlist-entries')->name('waitlist-entries.')->group(function () {
            Route::get('/', [WaitlistEntryController::class, 'index'])->name('index')->middleware('permission:'.PermissionEnum::WAITLIST_ENTRIES_VIEW->value);

            Route::middleware('permission:'.PermissionEnum::WAITLIST_ENTRIES_MANAGE->value)->group(function () {
                Route::get('export', [WaitlistEntryController::class, 'export'])->name('export');
                Route::delete('{waitlistEntry}', [WaitlistEntryController::class, 'destroy'])->name('destroy');
            });
        });

        // Contact messages. The export comes before {contactMessage}, which would match it.
        Route::prefix('contact-messages')->name('contact-messages.')->group(function () {
            Route::middleware('permission:'.PermissionEnum::CONTACT_MESSAGES_MANAGE->value)->group(function () {
                Route::get('export', [ContactMessageController::class, 'export'])->name('export');
                Route::patch('{contactMessage}', [ContactMessageController::class, 'update'])->name('update');
                Route::delete('{contactMessage}', [ContactMessageController::class, 'destroy'])->name('destroy');
            });

            Route::middleware('permission:'.PermissionEnum::CONTACT_MESSAGES_VIEW->value)->group(function () {
                Route::get('/', [ContactMessageController::class, 'index'])->name('index');
                Route::get('{contactMessage}', [ContactMessageController::class, 'show'])->name('show');
            });
        });
    });
