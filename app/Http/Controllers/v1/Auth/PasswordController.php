<?php

namespace App\Http\Controllers\v1\Auth;

use App\Enums\UserTypeEnum;
use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Services\Auth\PasswordService;
use Illuminate\Http\JsonResponse;

/**
 * Password reset (signed out) and change (signed in) for both audiences.
 */
class PasswordController extends BaseApiController
{
    public function __construct(private readonly PasswordService $passwordService) {}

    public function forgot(ForgotPasswordRequest $request, UserTypeEnum $userType): JsonResponse
    {
        $this->passwordService->sendResetLink($userType, $request->validated('email'));

        return $this->successResponse(message: 'If an account exists for this email, a password reset link has been sent.');
    }

    public function reset(ResetPasswordRequest $request, UserTypeEnum $userType): JsonResponse
    {
        $this->passwordService->reset($userType, $request->safe()->only(['email', 'token', 'password']));

        return $this->successResponse(message: 'Password reset. Please sign in with your new password.');
    }

    public function update(ChangePasswordRequest $request): JsonResponse
    {
        $this->passwordService->change($request->user(), $request->validated('password'));

        return $this->successResponse(message: 'Password changed. Other sessions have been signed out.');
    }
}
