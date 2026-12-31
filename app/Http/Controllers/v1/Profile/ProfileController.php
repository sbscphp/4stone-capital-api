<?php

namespace App\Http\Controllers\v1\Profile;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Profile\DeleteProfileRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\Profile\ProfileResource;
use App\Services\Profile\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own details, for both audiences. Only customers have a route to delete.
 */
class ProfileController extends BaseApiController
{
    public function __construct(private readonly ProfileService $profileService) {}

    public function show(Request $request): JsonResponse
    {
        return $this->successResponse(new ProfileResource($this->profileService->loadDetails($request->user())), 'Profile retrieved');
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $account = $this->profileService->update($request->user(), $request->validated());

        return $this->successResponse(new ProfileResource($account), 'Profile updated');
    }

    public function destroy(DeleteProfileRequest $request): JsonResponse
    {
        $this->profileService->delete($request->user());

        return $this->successResponse(message: 'Account deleted');
    }
}
