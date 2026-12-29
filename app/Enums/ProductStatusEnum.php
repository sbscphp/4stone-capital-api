<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Whether people can invest in a product. Separate from publishing: a page about a product may be
 * live long before the SEC approves it.
 */
enum ProductStatusEnum: string
{
    use HasEnumHelpers;

    /** Not approved by the SEC yet. */
    case DRAFT = 'draft';
    /** Approved, not open yet. */
    case APPROVED = 'approved';
    case OPEN = 'open';
    /** Takes no new money; existing holdings go on. */
    case CLOSED = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::DRAFT => $next === self::APPROVED,
            self::APPROVED, self::CLOSED => $next === self::OPEN,
            self::OPEN => $next === self::CLOSED,
        };
    }
}
