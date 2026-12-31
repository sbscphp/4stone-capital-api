<?php

use App\Http\Controllers\v1\AuditLog\AuditLogController;
use App\Http\Controllers\v1\Auth\PasswordController;
use App\Http\Controllers\v1\Media\MediaController;
use App\Http\Controllers\v1\Notification\NotificationController;
use App\Http\Controllers\v1\Profile\ProfileController;
use App\Http\Controllers\v1\Setting\SettingController;
use Illuminate\Support\Facades\Route;

/*
| Customer portal. Same controllers as admin.php; policies and visibleTo() scopes restrict
| each customer to their own client accounts.
| /api/v1/client/...
*/

Route::prefix('client')->name('client.')
    ->middleware(['auth:sanctum', 'user.type:customer', 'mfa.verified'])
    ->group(function () {
        // Own profile
        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->name('show');
            Route::patch('/', [ProfileController::class, 'update'])->name('update')->middleware('throttle:api');
            Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy')->middleware('throttle:auth');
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

        // Audit logs
        Route::prefix('audit-logs')->name('audit-logs.')->group(function () {
            Route::get('/', [AuditLogController::class, 'index'])->name('index');
        });
    });
