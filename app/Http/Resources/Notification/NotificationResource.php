<?php

namespace App\Http\Resources\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Through resource: `data` is also a property of JsonResource's wrapped output.
        $content = $this->resource->data;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'title' => $content['title'],
            'message' => $content['message'],
            'data' => $content['data'],
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}
