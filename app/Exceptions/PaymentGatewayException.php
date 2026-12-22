<?php

namespace App\Exceptions;

use App\Enums\PaymentGatewayEnum;
use Throwable;

/**
 * A payment gateway could not be reached or rejected a request. The client sees a generic
 * message; the gateway's own message stays in the logs via the previous exception.
 */
class PaymentGatewayException extends ApiException
{
    public function __construct(
        public readonly PaymentGatewayEnum $gateway,
        string $message = 'The payment provider could not process this request. Please try again.',
        int $status = 502,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }
}
