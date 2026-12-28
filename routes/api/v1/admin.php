<?php

use App\Http\Controllers\v1\Auth\PasswordController;
use App\Http\Controllers\v1\Setting\SettingController;
use Illuminate\Support\Facades\Route;

/*
| Back office. Put a `permission:{resource}.{action}` middleware (from PermissionEnum) on every
| route; policies add the per-record rules.
| /api/v1/admin/...
*/

Route::prefix('admin')->name('admin.')
    ->middleware(['auth:sanctum', 'user.type:admin', 'mfa.verified'])
    ->group(function () {
        Route::get('settings', [SettingController::class, 'show'])->name('settings.show');
        Route::patch('settings', [SettingController::class, 'update'])->name('settings.update')->middleware('throttle:auth');
        Route::put('settings/password', [PasswordController::class, 'update'])->name('password.update')->middleware('throttle:auth');
    });
