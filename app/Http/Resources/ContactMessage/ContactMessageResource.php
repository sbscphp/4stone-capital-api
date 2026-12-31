<?php

namespace App\Http\Resources\ContactMessage;

use App\Models\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The text is exactly what a visitor typed: show it as text, never as HTML.
 *
 * @mixin ContactMessage
 */
class ContactMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'subject' => $this->subject,
            'message' => $this->message,
            'consent_text' => $this->consent_text,
            'consented_at' => $this->consented_at,
            'is_handled' => $this->handled_at !== null,
            'handled_at' => $this->handled_at,
            'handled_by' => $this->whenLoaded('handledBy', fn () => $this->handledBy?->full_name),
            'created_at' => $this->created_at,
        ];
    }
}
