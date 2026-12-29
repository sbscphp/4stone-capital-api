<?php

use App\Http\Controllers\v1\AuditLog\AuditLogController;
use App\Http\Controllers\v1\Auth\PasswordController;
use App\Http\Controllers\v1\Media\AvatarController;
use App\Http\Controllers\v1\Media\MediaController;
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
        Route::get('settings', [SettingController::class, 'show'])->name('settings.show');
        Route::patch('settings', [SettingController::class, 'update'])->name('settings.update')->middleware('throttle:auth');
        Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update')->middleware('throttle:auth');

        Route::post('avatar', [AvatarController::class, 'store'])->name('avatar.store')->middleware('throttle:api');
        Route::delete('avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');

        // Onboarding documents.
        Route::get('media', [MediaController::class, 'index'])->name('media.index');
        Route::post('media', [MediaController::class, 'store'])->name('media.store')->middleware('throttle:api');
        Route::get('media/{media}', [MediaController::class, 'show'])->name('media.show');
        Route::patch('media/{media}', [MediaController::class, 'update'])->name('media.update');
        Route::delete('media/{media}', [MediaController::class, 'destroy'])->name('media.destroy');
        Route::post('media/{media}/download-link', [MediaController::class, 'downloadLink'])->name('media.download-link');

        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });
