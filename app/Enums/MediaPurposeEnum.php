<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * What a file was uploaded for. This decides who may see it, so it is set by the endpoint and never
 * by the client. Sizes and folders are in config/media.php.
 */
enum MediaPurposeEnum: string
{
    use HasEnumHelpers;

    /** Website files, managed by staff in the media library. */
    case CONTENT = 'content';
    /** Profile photo of an admin or customer. */
    case AVATAR = 'avatar';
    /** Identity and company papers a customer sends for onboarding. */
    case ONBOARDING_DOCUMENT = 'onboarding_document';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * Private files have no public address: each view needs a new link that soon expires.
     */
    public function isPrivate(): bool
    {
        return $this === self::ONBOARDING_DOCUMENT;
    }

    public function directory(): string
    {
        return config("media.purposes.{$this->value}.directory");
    }

    /**
     * @return array<int, MediaKindEnum>
     */
    public function kinds(): array
    {
        return array_map(MediaKindEnum::from(...), array_keys(config("media.purposes.{$this->value}.max_kb")));
    }

    public function maxKilobytes(MediaKindEnum $kind): int
    {
        return config("media.purposes.{$this->value}.max_kb.{$kind->value}");
    }

    /**
     * @return array<int, string>
     */
    public function mimeTypes(): array
    {
        return array_merge(...array_map(fn (MediaKindEnum $kind): array => $kind->mimeTypes(), $this->kinds()));
    }
}
