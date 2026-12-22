<?php

namespace App\Http\Controllers\v1\Webhook;

use App\Enums\PaymentGatewayEnum;
use App\Http\Controllers\BaseApiController;
use App\Services\Transaction\PaymentEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One receiver for every payment gateway: POST /api/v1/webhooks/payments/{gateway}. The adapter
 * verifies the signature; the event is stored once and processed on the queue, so this answers
 * fast and gateways stop retrying.
 */
class PaymentWebhookController extends BaseApiController
{
    public function __construct(private readonly PaymentEventService $paymentEventService) {}

    public function __invoke(Request $request, PaymentGatewayEnum $gateway): JsonResponse
    {
        $this->paymentEventService->receive($gateway, $request);

        return $this->successResponse(message: 'Webhook received.');
    }
}
