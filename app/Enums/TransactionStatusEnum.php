<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

enum TransactionStatusEnum: string
{
    use HasEnumHelpers;

    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
    case REVERSED = 'reversed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * A terminal transaction never changes status again; settlement code must check this first.
     */
    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::FAILED, self::REVERSED], true);
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::PENDING => in_array($next, [self::PROCESSING, self::COMPLETED, self::FAILED], true),
            self::PROCESSING => in_array($next, [self::COMPLETED, self::FAILED], true),
            self::COMPLETED => $next === self::REVERSED,
            self::FAILED, self::REVERSED => false,
        };
    }
}
