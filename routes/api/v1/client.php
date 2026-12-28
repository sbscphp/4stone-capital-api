<?php

use App\Http\Controllers\v1\AuditLog\AuditLogController;
use App\Http\Controllers\v1\Auth\PasswordController;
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

        Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
    });
