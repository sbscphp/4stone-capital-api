<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * What an uploaded file is. Accepted types are in config/media.php.
 */
enum MediaKindEnum: string
{
    use HasEnumHelpers;

    case IMAGE = 'image';
    case DOCUMENT = 'document';
    case VIDEO = 'video';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return array<int, string>
     */
    public function mimeTypes(): array
    {
        return config("media.mime_types.{$this->value}");
    }

    public function maxKilobytes(): int
    {
        return config("media.max_kb.{$this->value}");
    }

    public static function fromMimeType(?string $mimeType): ?self
    {
        return array_find(self::cases(), fn (self $kind): bool => in_array($mimeType, $kind->mimeTypes(), true));
    }
}
