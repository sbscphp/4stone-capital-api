<?php

namespace App\Http\Resources\AuditLog;

use App\Enums\UserTypeEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Services\AuditLog\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * Staff get the whole entry. A customer gets who did what and when; the IP address only on their
 * own entries, and never the recorded values.
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isStaffView = $request->user() instanceof Admin;
        $isOwn = $this->actor !== null && $request->user()->is($this->actor);

        return [
            'id' => $this->uuid,
            'event' => $this->event->value,
            'event_label' => $this->event->label(),
            'actor' => [
                'type' => $this->actor === null ? AuditLogService::SYSTEM_ACTOR : UserTypeEnum::forAccount($this->actor)->value,
                'id' => $this->actor?->uuid,
                'name' => $this->actor?->full_name,
                'email' => $this->when($isStaffView, fn () => $this->actor?->email),
            ],
            'is_own' => $isOwn,
            'client_account' => $this->clientAccount === null ? null : [
                'id' => $this->clientAccount->uuid,
                'type' => $this->clientAccount->type->value,
            ],
            'ip_address' => $this->when($isStaffView || $isOwn, $this->ip_address),
            $this->mergeWhen($isStaffView, fn (): array => [
                'subject' => $this->subject(),
                'old_values' => $this->old_values,
                'new_values' => $this->new_values,
                'metadata' => $this->metadata,
                'user_agent' => $this->user_agent,
                'request_id' => $this->request_id,
            ]),
            'created_at' => $this->created_at,
        ];
    }

    /**
     * The id is null when the record is gone or has only an internal id.
     *
     * @return array{type: string, id: string|null}|null
     */
    private function subject(): ?array
    {
        if ($this->auditable_type === null) {
            return null;
        }

        $hasPublicId = $this->auditable !== null && $this->auditable->getRouteKeyName() !== $this->auditable->getKeyName();

        return [
            'type' => Str::snake(class_basename($this->auditable_type)),
            'id' => $hasPublicId ? (string) $this->auditable->getRouteKey() : null,
        ];
    }
}
