<?php

namespace App\Http\Controllers\v1\Auth;

use App\Enums\OtpPurposeEnum;
use App\Enums\UserTypeEnum;
use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\VerifyMfaRequest;
use App\Http\Resources\Auth\AccessTokenResource;
use App\Services\Auth\AuthService;
use App\Services\Otp\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sign-in (password, then MFA code) and sign-out for both audiences. `$userType` is a route default set in routes/api/v1/auth.php.
 */
class AuthController extends BaseApiController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly OtpService $otpService,
    ) {}

    public function login(LoginRequest $request, UserTypeEnum $userType): JsonResponse
    {
        $login = $this->authService->login($userType, $request->validated(), $request->ip());

        return $this->successResponse(
            new AccessTokenResource($login),
            $login['account']->requiresMfa() ? 'Enter the code sent to your email' : 'Signed in',
        );
    }

    /**
     * Same as OtpController::verify with the `login` purpose.
     */
    public function verifyMfa(VerifyMfaRequest $request): JsonResponse
    {
        $login = $this->otpService->verify(
            $request->user(),
            OtpPurposeEnum::LOGIN,
            $request->validated('code'),
            ip: $request->ip()
        );

        return $this->successResponse(new AccessTokenResource($login), 'Signed in');
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return $this->successResponse(message: 'Signed out');
    }
}
