<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;
use App\Models\Contracts\Publishable;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Content that is made of sections, goes through publishing, and can be linked to from a section.
 */
enum PublishableTypeEnum: string
{
    use HasEnumHelpers;

    case PAGE = 'page';
    case PRODUCT = 'product';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return class-string<Model&Publishable>
     */
    public function model(): string
    {
        return match ($this) {
            self::PAGE => Page::class,
            self::PRODUCT => Product::class,
        };
    }

    /**
     * Name of the ContentVersion relation with the content of this type that a version links to.
     */
    public function relation(): string
    {
        return str($this->value)->plural()->toString();
    }

    public function viewPermission(): PermissionEnum
    {
        return match ($this) {
            self::PAGE => PermissionEnum::CONTENT_VIEW,
            self::PRODUCT => PermissionEnum::PRODUCTS_VIEW,
        };
    }

    public function managePermission(): PermissionEnum
    {
        return match ($this) {
            self::PAGE => PermissionEnum::CONTENT_MANAGE,
            self::PRODUCT => PermissionEnum::PRODUCTS_MANAGE,
        };
    }

    /**
     * @param  class-string  $model
     */
    public static function fromModel(string $model): self
    {
        return array_find(self::cases(), fn (self $type): bool => $type->model() === $model)
            ?? throw new LogicException("{$model} is not in PublishableTypeEnum.");
    }
}
