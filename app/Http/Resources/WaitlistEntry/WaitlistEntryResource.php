<?php

namespace App\Http\Resources\WaitlistEntry;

use App\Models\WaitlistEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WaitlistEntry
 */
class WaitlistEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'product' => $this->whenLoaded('product', fn (): array => ['id' => $this->product->uuid, 'name' => $this->product->name]),
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'country' => $this->country,
            'consent_text' => $this->consent_text,
            'consented_at' => $this->consented_at,
            'created_at' => $this->created_at,
        ];
    }
}
