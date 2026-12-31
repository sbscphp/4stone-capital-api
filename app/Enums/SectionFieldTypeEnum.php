<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * The kinds of field a section type can be made of. Section types are data that staff create; this
 * list is code, because each kind is validated by SectionValidator and rendered by SectionResolver.
 */
enum SectionFieldTypeEnum: string
{
    use HasEnumHelpers;

    case TEXT = 'text';
    case RICH_TEXT = 'rich_text';
    case NUMBER = 'number';
    case BOOLEAN = 'boolean';
    case SELECT = 'select';
    case DATE = 'date';
    case LINK = 'link';
    case MEDIA = 'media';
    case REFERENCE = 'reference';
    case ARTICLE_CATEGORY = 'article_category';
    case REPEATER = 'repeater';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * Whether `is_multiple` may turn the field into a list. Anything else repeats with a repeater.
     */
    public function canBeMultiple(): bool
    {
        return in_array($this, [self::SELECT, self::MEDIA, self::REFERENCE, self::ARTICLE_CATEGORY], true);
    }

    /**
     * Settings a definition of this kind accepts, besides those every field has.
     *
     * @return array<int, string>
     */
    public function settings(): array
    {
        $own = match ($this) {
            self::TEXT => ['is_multiline', 'min', 'max'],
            self::RICH_TEXT => ['max'],
            self::NUMBER => ['min', 'max'],
            self::SELECT => ['choices'],
            self::MEDIA => ['kinds'],
            self::REFERENCE => ['reference_types'],
            self::REPEATER => ['fields', 'min_items', 'max_items'],
            self::BOOLEAN, self::DATE, self::LINK, self::ARTICLE_CATEGORY => [],
        };

        return $this->canBeMultiple() ? [...$own, 'is_multiple', 'min_items', 'max_items'] : $own;
    }
}
