<?php

namespace App\Http\Controllers\v1\SystemSetting;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\SystemSetting\UpdateSystemSettingRequest;
use App\Http\Resources\SystemSetting\SystemSettingResource;
use App\Services\SystemSetting\SystemSettingService;
use Illuminate\Http\JsonResponse;

/**
 * Platform-wide settings. A user's own preferences are in SettingController.
 */
class SystemSettingController extends BaseApiController
{
    public function __construct(private readonly SystemSettingService $systemSettingService) {}

    public function index(): JsonResponse
    {
        return $this->successResponse(SystemSettingResource::collection($this->systemSettingService->all()), 'System settings retrieved');
    }

    public function update(UpdateSystemSettingRequest $request): JsonResponse
    {
        $this->systemSettingService->update($request->user(), $request->validated('settings'));

        return $this->successResponse(SystemSettingResource::collection($this->systemSettingService->all()), 'System settings updated');
    }
}
