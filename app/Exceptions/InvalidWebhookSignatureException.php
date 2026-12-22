<?php

namespace App\Exceptions;

/**
 * A webhook arrived without a valid signature for the gateway it claims to come from.
 */
class InvalidWebhookSignatureException extends ApiException
{
    public function __construct(string $message = 'Invalid webhook signature.')
    {
        parent::__construct($message, 401);
    }
}
