<?php

namespace App\Http\Resources\Otp;

use App\Models\OneTimePassword;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the client needs for its countdowns. Never the code itself.
 *
 * @mixin OneTimePassword
 */
class OtpResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'purpose' => $this->purpose->value,
            'expires_at' => $this->expires_at,
            'resend_available_at' => $this->resendAvailableAt(),
        ];
    }
}
