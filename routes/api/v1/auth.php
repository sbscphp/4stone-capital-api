<?php

use App\Enums\UserTypeEnum;
use App\Http\Controllers\v1\Admin\AdminInvitationController;
use App\Http\Controllers\v1\Auth\AuthController;
use App\Http\Controllers\v1\Auth\PasswordController;
use App\Http\Controllers\v1\Otp\OtpController;
use Illuminate\Support\Facades\Route;

/*
| Authentication for both audiences. Admins and customers log in on separate endpoints because
| the same email may belong to one of each. The `userType` default tells the shared controllers
| which one a route serves; it is not part of the URL.
| mfa/verify takes the limited token that login returns when MFA is needed. The otp routes take that
| token or a full one, depending on the purpose of the code.
| A signed-in user's own password and settings live in client.php and admin.php.
| /api/v1/auth/{client|admin}/...
*/

Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function () {
    Route::prefix('client')->name('client.')->group(function () {
        Route::post('signin', [AuthController::class, 'login'])->name('login')->defaults('userType', UserTypeEnum::CUSTOMER->value);
        Route::post('password/forgot', [PasswordController::class, 'forgot'])->name('password.forgot')->defaults('userType', UserTypeEnum::CUSTOMER->value);
        Route::post('password/reset', [PasswordController::class, 'reset'])->name('password.reset')->defaults('userType', UserTypeEnum::CUSTOMER->value);

        Route::middleware(['auth:sanctum', 'user.type:customer'])->group(function () {
            Route::post('mfa/verify', [AuthController::class, 'verifyMfa'])->name('mfa.verify')->middleware('mfa.pending');
            Route::post('otp/generate', [OtpController::class, 'generate'])->name('otp.generate');
            Route::post('otp/resend', [OtpController::class, 'resend'])->name('otp.resend');
            Route::post('otp/verify', [OtpController::class, 'verify'])->name('otp.verify');
            Route::post('signout', [AuthController::class, 'logout'])->name('logout');
        });
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::post('signin', [AuthController::class, 'login'])->name('login')->defaults('userType', UserTypeEnum::ADMIN->value);
        Route::post('password/forgot', [PasswordController::class, 'forgot'])->name('password.forgot')->defaults('userType', UserTypeEnum::ADMIN->value);
        Route::post('password/reset', [PasswordController::class, 'reset'])->name('password.reset')->defaults('userType', UserTypeEnum::ADMIN->value);
        Route::post('invitation/accept', [AdminInvitationController::class, 'accept'])->name('invitation.accept');

        Route::middleware(['auth:sanctum', 'user.type:admin'])->group(function () {
            Route::post('mfa/verify', [AuthController::class, 'verifyMfa'])->name('mfa.verify')->middleware('mfa.pending');
            Route::post('otp/generate', [OtpController::class, 'generate'])->name('otp.generate');
            Route::post('otp/resend', [OtpController::class, 'resend'])->name('otp.resend');
            Route::post('otp/verify', [OtpController::class, 'verify'])->name('otp.verify');
            Route::post('signout', [AuthController::class, 'logout'])->name('logout');
        });
    });
});
