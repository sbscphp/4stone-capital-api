<?php

namespace App\Http\Controllers\v1\Otp;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Otp\SendOtpRequest;
use App\Http\Requests\Otp\VerifyOtpRequest;
use App\Http\Resources\Otp\OtpResource;
use App\Services\Otp\OtpService;
use Illuminate\Http\JsonResponse;

/**
 * One-time codes for every purpose in OtpPurposeEnum. Verifying a code also completes the
 * operation it was for, so the reply to `verify` depends on the purpose.
 */
class OtpController extends BaseApiController
{
    public function __construct(private readonly OtpService $otpService) {}

    public function generate(SendOtpRequest $request): JsonResponse
    {
        $otp = $this->otpService->generate($request->user(), $request->purpose(), $request->metadata());

        return $this->successResponse(new OtpResource($otp), 'Enter the code sent to your email');
    }

    public function resend(SendOtpRequest $request): JsonResponse
    {
        $otp = $this->otpService->resend($request->user(), $request->purpose(), $request->metadata());

        return $this->successResponse(new OtpResource($otp), 'A new code has been sent to your email');
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $purpose = $request->purpose();
        $result = $this->otpService->verify($request->user(), $purpose, $request->validated('code'), $request->metadata(), $request->ip());

        return $this->successResponse($purpose->toResource($result), $purpose->successMessage());
    }
}
