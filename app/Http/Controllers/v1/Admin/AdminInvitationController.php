<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Admin\AcceptAdminInvitationRequest;
use App\Http\Resources\Admin\AdminResource;
use App\Models\Admin;
use App\Services\Admin\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The invitation that lets a new staff member set their password.
 */
class AdminInvitationController extends BaseApiController
{
    public function __construct(private readonly AdminService $adminService) {}

    public function resend(Request $request, Admin $admin): JsonResponse
    {
        Gate::authorize('update', $admin);

        return $this->successResponse(new AdminResource($this->adminService->resendInvitation($request->user(), $admin)), 'Invitation sent');
    }

    public function accept(AcceptAdminInvitationRequest $request): JsonResponse
    {
        $this->adminService->acceptInvitation($request->validated('token'), $request->validated('password'));

        return $this->successResponse(message: 'Account activated. Please sign in.');
    }
}
