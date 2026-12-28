<?php

namespace App\Http\Controllers\v1\Role;

use App\Enums\PermissionEnum;
use App\Http\Controllers\BaseApiController;
use App\Http\Resources\Role\PermissionResource;
use Illuminate\Http\JsonResponse;

/**
 * The permissions a role can be given. Fixed in code, so read-only.
 */
class PermissionController extends BaseApiController
{
    public function index(): JsonResponse
    {
        return $this->successResponse(PermissionResource::collection(PermissionEnum::cases()), 'Permissions retrieved');
    }
}
