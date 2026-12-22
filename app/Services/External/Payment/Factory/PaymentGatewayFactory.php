<?php

namespace App\Services\External\Payment\Factory;

use App\Enums\PaymentGatewayEnum;
use App\Models\Transaction;
use App\Services\External\Payment\Contracts\PaymentGatewayContract;
use Illuminate\Contracts\Container\Container;

/**
 * The one place that picks a gateway. New payments use the configured default
 * (`PAYMENT_GATEWAY`); an existing transaction always goes back to the gateway that created it.
 * Adapters are resolved from the container, so tests can swap one with `$this->mock()`.
 */
class PaymentGatewayFactory
{
    public function __construct(private readonly Container $container) {}

    public function make(?PaymentGatewayEnum $gateway = null): PaymentGatewayContract
    {
        return $this->container->make(($gateway ?? $this->default())->adapter());
    }

    public function forTransaction(Transaction $transaction): PaymentGatewayContract
    {
        return $this->make($transaction->gateway);
    }

    public function default(): PaymentGatewayEnum
    {
        return PaymentGatewayEnum::from((string) config('services.payment.default'));
    }
}
