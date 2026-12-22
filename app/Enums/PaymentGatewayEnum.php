<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;
use App\Services\External\Payment\Adapters\AlajePayAdapter;
use App\Services\External\Payment\Adapters\FlutterwaveAdapter;
use App\Services\External\Payment\Adapters\PaystackAdapter;
use App\Services\External\Payment\Contracts\PaymentGatewayContract;

/**
 * Supported payment gateways. The value is stored on every transaction, so a transaction is always
 * verified and reconciled through the gateway that created it, even after the default changes.
 */
enum PaymentGatewayEnum: string
{
    use HasEnumHelpers;

    case ALAJEPAY = 'alajepay';
    case PAYSTACK = 'paystack';
    case FLUTTERWAVE = 'flutterwave';

    public function label(): string
    {
        return match ($this) {
            self::ALAJEPAY => 'AlajePay',
            self::PAYSTACK => 'Paystack',
            self::FLUTTERWAVE => 'Flutterwave',
        };
    }

    /**
     * @return class-string<PaymentGatewayContract>
     */
    public function adapter(): string
    {
        return match ($this) {
            self::ALAJEPAY => AlajePayAdapter::class,
            self::PAYSTACK => PaystackAdapter::class,
            self::FLUTTERWAVE => FlutterwaveAdapter::class,
        };
    }
}
