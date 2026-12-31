<?php

namespace App\Http\Controllers\v1\Notification;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Notification\ListNotificationRequest;
use App\Http\Resources\Notification\NotificationResource;
use App\Services\Notification\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own in-app notifications, for both audiences.
 */
class NotificationController extends BaseApiController
{
    public function __construct(private readonly NotificationService $notificationService) {}

    /**
     * `meta.unread_count` is for the badge, whatever the filters.
     */
    public function index(ListNotificationRequest $request): JsonResponse
    {
        $notifications = $this->notificationService->paginate($request->user(), $request->validated());

        return $this->paginatedResponse(
            NotificationResource::collection($notifications),
            'Notifications retrieved',
            ['unread_count' => $this->notificationService->unreadCount($request->user())],
        );
    }

    public function read(Request $request, string $notification): JsonResponse
    {
        return $this->successResponse(new NotificationResource($this->notificationService->markAsRead($request->user(), $notification)), 'Notification read');
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->notificationService->markAllAsRead($request->user());

        return $this->successResponse(message: 'Notifications read');
    }
}
