<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * State of one content version. Content has at most one published version, and at most one version
 * being worked on (see working()).
 */
enum ContentStatusEnum: string
{
    use HasEnumHelpers;

    case DRAFT = 'draft';
    case IN_REVIEW = 'in_review';
    case SCHEDULED = 'scheduled';
    case PUBLISHED = 'published';
    /** Was published, then replaced or taken down. */
    case ARCHIVED = 'archived';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * @return array<int, self>
     */
    public static function working(): array
    {
        return [self::DRAFT, self::IN_REVIEW, self::SCHEDULED];
    }

    /**
     * Versions whose files must not be deleted: live, or about to be.
     *
     * @return array<int, self>
     */
    public static function current(): array
    {
        return [...self::working(), self::PUBLISHED];
    }
}
