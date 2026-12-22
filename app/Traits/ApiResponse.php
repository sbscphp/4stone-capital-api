<?php

namespace App\Traits;

use App\Responsers\JsonResponser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\Response;

/**
 * Response helpers for controllers. Errors are normally thrown (ApiException, validation,
 * authorization) and rendered centrally; errorResponse() is for the rare expected branch.
 */
trait ApiResponse
{
    protected function successResponse(mixed $data = null, string $message = 'Operation successful', int $status = Response::HTTP_OK): JsonResponse
    {
        return JsonResponser::success($data, $message, $status);
    }

    protected function createdResponse(mixed $data = null, string $message = 'Resource created successfully'): JsonResponse
    {
        return JsonResponser::success($data, $message, Response::HTTP_CREATED);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function paginatedResponse(JsonResource $collection, string $message = 'Data retrieved successfully', array $meta = []): JsonResponse
    {
        return JsonResponser::paginated($collection, $message, $meta);
    }

    protected function errorResponse(string $message, int $status = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        return JsonResponser::error($message, $status);
    }
}
