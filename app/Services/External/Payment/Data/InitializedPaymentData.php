<?php

namespace App\Services\External\Payment\Data;

final readonly class InitializedPaymentData
{
    /**
     * @param  string  $gatewayReference  the reference the gateway verifies and reports by
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $gatewayReference,
        public string $checkoutUrl,
        public array $raw = [],
    ) {}
}
