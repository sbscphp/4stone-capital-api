<?php

namespace App\Services\External\Payment\Data;

use App\Enums\PaymentEventTypeEnum;

final readonly class WebhookEventData
{
    /**
     * @param  string  $event  the gateway's own event name
     * @param  ?string  $reference  the gateway reference the event is about
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $event,
        public PaymentEventTypeEnum $type,
        public ?string $reference,
        public array $payload,
    ) {}
}
