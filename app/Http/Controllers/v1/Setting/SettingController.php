<?php

namespace App\Http\Controllers\v1\Setting;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Setting\UpdateSettingRequest;
use App\Http\Resources\Setting\SettingResource;
use App\Services\Setting\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own settings and preferences, for both audiences.
 */
class SettingController extends BaseApiController
{
    public function __construct(private readonly SettingService $settingService) {}

    public function show(Request $request): JsonResponse
    {
        return $this->successResponse(new SettingResource($request->user()), 'Settings retrieved');
    }

    public function update(UpdateSettingRequest $request): JsonResponse
    {
        $account = $this->settingService->update($request->user(), $request->validated());

        return $this->successResponse(new SettingResource($account), 'Settings updated');
    }
}
