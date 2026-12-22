<?php

namespace App\Services\External\Payment\Adapters;

use App\Enums\PaymentGatewayEnum;
use App\Exceptions\PaymentGatewayException;
use App\Services\External\HttpClientService;
use App\Services\External\Payment\Contracts\PaymentGatewayContract;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use LogicException;
use Throwable;

/**
 * Shared plumbing for gateway adapters: credentials from `services.payment.gateways.{gateway}`,
 * Bearer auth, and turning every transport or API failure into a PaymentGatewayException.
 */
abstract class AbstractPaymentGatewayAdapter extends HttpClientService implements PaymentGatewayContract
{
    protected function baseUrl(): string
    {
        return (string) $this->config('url');
    }

    protected function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->config('secret_key')];
    }

    protected function failed(RequestException|ConnectionException $exception): Throwable
    {
        return new PaymentGatewayException($this->gateway(), previous: $exception);
    }

    protected function config(string $key): mixed
    {
        $value = config("services.payment.gateways.{$this->gateway()->value}.{$key}");

        if (blank($value)) {
            throw new LogicException("Payment gateway [{$this->gateway()->value}] is missing config [{$key}].");
        }

        return $value;
    }

    /**
     * Return the `data` of a successful envelope; a 2xx with `status: false` is still a failure.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    protected function data(array $response, string $successFlag = 'status'): array
    {
        $status = $response[$successFlag] ?? null;

        if (($status !== true && $status !== 'success') || ! is_array($response['data'] ?? null)) {
            throw new PaymentGatewayException($this->gateway());
        }

        return $response['data'];
    }

    /**
     * Convert a major-unit amount (naira) to kobo without float arithmetic.
     */
    protected function toKobo(int|float|string $amount): int
    {
        return (int) bcmul((string) $amount, '100', 0);
    }

    /**
     * Convert kobo to a major-unit amount with two decimals, e.g. 150050 → "1500.50".
     */
    protected function toMajorUnit(int $kobo): string
    {
        return bcdiv((string) $kobo, '100', 2);
    }

    protected function parseDate(mixed $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value) : null;
    }

    protected function signatureMatches(string $expected, ?string $given): bool
    {
        return filled($given) && hash_equals($expected, $given);
    }

    abstract public function gateway(): PaymentGatewayEnum;
}
