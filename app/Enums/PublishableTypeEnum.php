<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;
use App\Models\Article;
use App\Models\Contracts\Publishable;
use App\Models\Page;
use App\Models\Product;
use App\Models\SiteBlock;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Content that is made of sections and goes through publishing.
 */
enum PublishableTypeEnum: string
{
    use HasEnumHelpers;

    case PAGE = 'page';
    case PRODUCT = 'product';
    case ARTICLE = 'article';
    case SITE_BLOCK = 'site_block';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * @return class-string<Model&Publishable>
     */
    public function model(): string
    {
        return match ($this) {
            self::PAGE => Page::class,
            self::PRODUCT => Product::class,
            self::ARTICLE => Article::class,
            self::SITE_BLOCK => SiteBlock::class,
        };
    }

    /**
     * Types a section can link to: those with a page of their own on the website.
     *
     * @return array<int, self>
     */
    public static function linkable(): array
    {
        return [self::PAGE, self::PRODUCT, self::ARTICLE];
    }

    /**
     * Name of the ContentVersion relation with the content of this type that a version links to. Only for linkable() types.
     */
    public function relation(): string
    {
        return str($this->value)->plural()->toString();
    }

    public function viewPermission(): PermissionEnum
    {
        return match ($this) {
            self::PAGE, self::ARTICLE, self::SITE_BLOCK => PermissionEnum::CONTENT_VIEW,
            self::PRODUCT => PermissionEnum::PRODUCTS_VIEW,
        };
    }

    public function managePermission(): PermissionEnum
    {
        return match ($this) {
            self::PAGE, self::ARTICLE, self::SITE_BLOCK => PermissionEnum::CONTENT_MANAGE,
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
