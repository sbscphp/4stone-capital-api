<?php

namespace App\Http\Resources\Admin;

use App\Enums\AccountStatusEnum;
use App\Http\Resources\Setting\SettingResource;
use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Admin
 */
class AdminResource extends JsonResource
{
    private bool $showSettings = false;

    /**
     * Personal settings are for the account's owner, so they are left out unless asked for.
     *
     * Not a constructor argument: collection() passes each item's key as the second one.
     */
    public function withSettings(bool $showSettings = true): static
    {
        $this->showSettings = $showSettings;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => $this->whenLoaded('avatar', fn () => $this->avatar?->url),
            'status' => $this->status->value,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('name')),
            'invitation' => $this->when($this->status === AccountStatusEnum::PENDING, fn (): array => [
                'sent_at' => $this->invitation_sent_at,
                'expires_at' => $this->invitation_expires_at,
                'resend_available_at' => $this->invitationResendAvailableAt(),
                'is_expired' => $this->isInvitationExpired(),
            ]),
            'invited_by' => $this->whenLoaded('invitedBy', fn (): ?array => $this->invitedBy === null ? null : ['id' => $this->invitedBy->uuid, 'name' => $this->invitedBy->full_name]),
            'last_login_at' => $this->last_login_at,
            'created_at' => $this->created_at,
            'settings' => $this->when($this->showSettings, fn (): SettingResource => new SettingResource($this->resource)),
        ];
    }
}
