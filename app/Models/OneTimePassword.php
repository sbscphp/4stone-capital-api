<?php

namespace App\Models;

use App\Enums\OtpPurposeEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A pending one-time code. Written and checked only through OtpService.
 */
#[Fillable(['account_type', 'account_id', 'purpose', 'code_hash', 'metadata_hash', 'attempts', 'sent_at', 'expires_at'])]
#[Hidden(['code_hash', 'metadata_hash'])]
class OneTimePassword extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => OtpPurposeEnum::class,
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function resendAvailableAt(): CarbonInterface
    {
        return $this->sent_at->copy()->addSeconds((int) config('auth.otp.resend_seconds'));
    }

    public function account(): MorphTo
    {
        return $this->morphTo();
    }
}
