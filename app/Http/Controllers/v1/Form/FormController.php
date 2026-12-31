<?php

namespace App\Http\Controllers\v1\Form;

use App\Enums\SystemSettingEnum;
use App\Http\Controllers\BaseApiController;
use App\Http\Resources\Form\FormOptionsResource;
use App\Services\SystemSetting\SystemSettingService;
use Illuminate\Http\JsonResponse;

/**
 * What the website needs to show its public forms.
 */
class FormController extends BaseApiController
{
    public function options(SystemSettingService $systemSettingService): JsonResponse
    {
        return $this->successResponse(new FormOptionsResource((string) $systemSettingService->value(SystemSettingEnum::FORM_CONSENT_TEXT)), 'Form options retrieved');
    }
}
