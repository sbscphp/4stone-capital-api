<?php

namespace App\Http\Controllers\v1\AuditLog;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\AuditLog\ListAuditLogRequest;
use App\Http\Resources\AuditLog\AuditLogResource;
use App\Models\AuditLog;
use App\Services\AuditLog\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Staff see every entry; customers see what AuditLog::visibleTo() allows.
 */
class AuditLogController extends BaseApiController
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    public function index(ListAuditLogRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $auditLogs = $this->auditLogService->paginate($request->user(), $request->validated());

        return $this->paginatedResponse(AuditLogResource::collection($auditLogs), 'Audit logs retrieved');
    }

    public function show(AuditLog $auditLog): JsonResponse
    {
        Gate::authorize('view', $auditLog);

        return $this->successResponse(new AuditLogResource($auditLog->load(['actor', 'auditable', 'clientAccount'])), 'Audit log retrieved');
    }
}
