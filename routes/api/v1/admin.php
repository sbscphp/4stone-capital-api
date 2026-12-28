<?php

use App\Enums\PermissionEnum;
use App\Http\Controllers\v1\Admin\AdminController;
use App\Http\Controllers\v1\Admin\AdminInvitationController;
use App\Http\Controllers\v1\AuditLog\AuditLogController;
use App\Http\Controllers\v1\Auth\PasswordController;
use App\Http\Controllers\v1\Role\PermissionController;
use App\Http\Controllers\v1\Role\RoleController;
use App\Http\Controllers\v1\Setting\SettingController;
use App\Http\Controllers\v1\SystemSetting\SystemSettingController;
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
    });
