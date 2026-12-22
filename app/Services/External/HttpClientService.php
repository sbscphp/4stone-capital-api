<?php

namespace App\Services\External;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base for every integration that talks to an external HTTP API.
 *
 * Subclasses declare where and how to connect and call the verb helpers, which return the
 * decoded JSON body. Every request is JSON in/out, has timeouts, carries our request id, throws on
 * a final non-2xx, and logs failures without bodies (they can hold personal or card data).
 *
 * Retries: reads (GET, and POSTs marked `retryable`) retry on connection errors, 429 and 5xx.
 * A POST that changes state retries **only** with an idempotency key the provider honours, so a
 * retry can never create a second payment or payout.
 */
abstract class HttpClientService
{
    /**
     * Base URL of the API, e.g. "https://api.paystack.co".
     */
    abstract protected function baseUrl(): string;

    /**
     * Headers sent with every request (e.g. Authorization).
     *
     * @return array<string, string>
     */
    protected function headers(): array
    {
        return [];
    }

    /**
     * Header name the provider reads an idempotency key from, or null when it has none.
     */
    protected function idempotencyHeader(): ?string
    {
        return null;
    }

    protected function timeout(): int
    {
        return 30;
    }

    protected function connectTimeout(): int
    {
        return 10;
    }

    /**
     * Total attempts for a retryable request (1 = no retry).
     */
    protected function attempts(): int
    {
        return 3;
    }

    /**
     * Base delay between attempts in milliseconds; doubled on every retry.
     */
    protected function retryDelay(): int
    {
        return 300;
    }

    /**
     * Turn a transport or HTTP failure into the exception callers should see. Override to wrap it
     * in a domain exception; the default rethrows it unchanged.
     */
    protected function failed(RequestException|ConnectionException $exception): Throwable
    {
        return $exception;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     */
    protected function get(string $uri, array $query = []): array
    {
        return $this->send('GET', $uri, ['query' => $query], retryable: true)->json() ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $retryable  true only for POSTs that read rather than write (e.g. account lookup)
     * @return array<mixed>
     */
    protected function post(string $uri, array $data = [], ?string $idempotencyKey = null, bool $retryable = false): array
    {
        $headers = [];

        if ($idempotencyKey !== null && $this->idempotencyHeader() !== null) {
            $headers[$this->idempotencyHeader()] = $idempotencyKey;
            $retryable = true;
        }

        return $this->send('POST', $uri, ['json' => $data, 'headers' => $headers], $retryable)->json() ?? [];
    }

    /**
     * Send a request and return the raw response. Throws (via failed()) on a final non-2xx.
     *
     * @param  array<string, mixed>  $options  Guzzle request options (query, json, headers, ...)
     */
    protected function send(string $method, string $uri, array $options = [], bool $retryable = false): Response
    {
        $startedAt = microtime(true);

        try {
            return $this->request($retryable)->send($method, ltrim($uri, '/'), $options)->throw();
        } catch (RequestException|ConnectionException $exception) {
            Log::warning(class_basename(static::class).' request failed', [
                'method' => $method,
                'path' => parse_url($uri, PHP_URL_PATH),
                'status' => $exception instanceof RequestException ? $exception->response->status() : null,
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
            ]);

            throw $this->failed($exception);
        }
    }

    protected function request(bool $retryable): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl(), '/'))
            ->acceptJson()
            ->asJson()
            ->withHeaders(array_filter([...$this->headers(), 'X-Request-ID' => Context::get('request_id')]))
            ->timeout($this->timeout())
            ->connectTimeout($this->connectTimeout());

        if (! $retryable) {
            return $request;
        }

        return $request->retry(
            $this->attempts(),
            fn (int $attempt): int => $this->retryDelay() * (2 ** ($attempt - 1)),
            fn (Throwable $exception): bool => $this->shouldRetry($exception),
            throw: false,
        );
    }

    /**
     * Retry transient failures only: connection errors, rate limits and server errors.
     */
    protected function shouldRetry(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception instanceof RequestException
            && ($exception->response->status() === 429 || $exception->response->serverError());
    }
}
