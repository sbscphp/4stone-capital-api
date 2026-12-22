<?php

namespace App\Responsers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Context;

/**
 * Builds the one JSON envelope every API response uses, success or error:
 *
 *     { "success": bool, "message": string, "data": mixed, "errors"?: object, "meta": { request_id, timestamp, ... } }
 *
 * Paginated responses add the paginator's `meta` and `links`. The request id is the one
 * AssignRequestId put in Context, so a response can be traced to its logs and audit entries.
 */
class JsonResponser
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(mixed $data = null, string $message = 'Operation successful', int $status = 200, array $meta = []): JsonResponse
    {
        return self::respond(true, $message, $data, $status, meta: $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function paginated(JsonResource $collection, string $message = 'Data retrieved successfully', array $meta = []): JsonResponse
    {
        $page = $collection->response()->getData(true);

        return self::respond(
            true,
            $message,
            $page['data'] ?? [],
            200,
            meta: [...($page['meta'] ?? []), ...$meta],
            links: $page['links'] ?? null,
        );
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     */
    public static function error(string $message, int $status = 400, array $errors = []): JsonResponse
    {
        return self::respond(false, $message, null, $status, $errors);
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>|null  $links
     */
    private static function respond(bool $success, string $message, mixed $data, int $status, array $errors = [], array $meta = [], ?array $links = null): JsonResponse
    {
        return response()->json(array_filter([
            'success' => $success,
            'message' => $message,
            'data' => $data,
            'errors' => $errors === [] ? null : $errors,
            'links' => $links,
            'meta' => [
                ...$meta,
                'request_id' => Context::get('request_id'),
                'timestamp' => now()->toIso8601String(),
            ],
        ], fn (mixed $value, string $key): bool => $value !== null || $key === 'data', ARRAY_FILTER_USE_BOTH), $status);
    }
}
