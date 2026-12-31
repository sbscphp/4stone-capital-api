<?php

namespace App\Http\Controllers\v1\Calculator;

use App\Enums\SystemSettingEnum;
use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Calculator\AmortizeRequest;
use App\Http\Requests\Calculator\ProjectInvestmentRequest;
use App\Http\Resources\Calculator\CalculationResource;
use App\Http\Resources\Calculator\CalculatorOptionsResource;
use App\Services\Calculator\CalculatorService;
use App\Services\SystemSetting\SystemSettingService;
use Illuminate\Http\JsonResponse;

class CalculatorController extends BaseApiController
{
    public function __construct(
        private readonly CalculatorService $calculatorService,
        private readonly SystemSettingService $systemSettingService,
    ) {}

    public function options(): JsonResponse
    {
        return $this->successResponse(new CalculatorOptionsResource($this->disclaimer()), 'Calculator options retrieved');
    }

    public function projectInvestment(ProjectInvestmentRequest $request): JsonResponse
    {
        $projection = $this->calculatorService->projectInvestment($request->validated());

        return $this->successResponse(new CalculationResource($projection, $this->disclaimer()), 'Investment projected');
    }

    public function amortize(AmortizeRequest $request): JsonResponse
    {
        $amortization = $this->calculatorService->amortize($request->validated());

        return $this->successResponse(new CalculationResource($amortization, $this->disclaimer()), 'Repayments calculated');
    }

    private function disclaimer(): string
    {
        return (string) $this->systemSettingService->value(SystemSettingEnum::CALCULATOR_DISCLAIMER);
    }
}
