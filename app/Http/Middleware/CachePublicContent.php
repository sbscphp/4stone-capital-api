<?php

namespace App\Http\Middleware;

use App\Services\Content\PublicContentCache;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the replies of the public content endpoints. Only requests with a limited number of
 * variants are kept: with free text such as `search`, anyone could fill the cache with copies.
 */
class CachePublicContent
{
    /** Query parameters a kept request may have, and what they may look like. */
    private const CACHEABLE = [
        'page' => '/^[1-9]\d{0,3}$/D',
        'per_page' => '/^([1-9]\d?|100)$/D',
        'category' => '/^[a-z0-9-]{1,150}$/D',
        'type' => '/^[a-z_]{1,50}$/D',
        'risk_level' => '/^[a-z_]{1,50}$/D',
        'status' => '/^[a-z_]{1,50}$/D',
    ];

    public function __construct(private readonly PublicContentCache $cache) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ((int) config('content.cache_minutes') <= 0 || ! $this->isCacheable($request)) {
            return $next($request);
        }

        $query = $request->query();
        ksort($query);
        $response = null;

        // With the host, because pagination links contain it.
        $body = $this->cache->remember(
            $request->schemeAndHttpHost().$request->getPathInfo().'?'.http_build_query($query),
            function () use ($request, $next, &$response): ?string {
                $response = $next($request);

                return $this->isWorthKeeping($response) ? $response->getContent() : null;
            },
        );

        return $response ?? $this->fromCache($body);
    }

    private function isCacheable(Request $request): bool
    {
        foreach ($request->query() as $name => $value) {
            if (! is_string($value) || ! isset(self::CACHEABLE[$name]) || preg_match(self::CACHEABLE[$name], $value) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * Not errors, and not empty pages of a list: there are endless page numbers and categories
     * without content.
     */
    private function isWorthKeeping(Response $response): bool
    {
        return $response instanceof JsonResponse && $response->getStatusCode() === 200 && $response->getData(true)['data'] !== [];
    }

    /**
     * The request id and time are those of this request.
     */
    private function fromCache(string $body): JsonResponse
    {
        // As objects, so an empty {} does not come back as [].
        $envelope = json_decode($body);
        $envelope->meta->request_id = Context::get('request_id');
        $envelope->meta->timestamp = now()->toIso8601String();

        return response()->json($envelope);
    }
}
