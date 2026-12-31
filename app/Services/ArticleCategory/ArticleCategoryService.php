<?php

namespace App\Services\ArticleCategory;

use App\Enums\AuditEventEnum;
use App\Enums\ContentStatusEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\ArticleCategory;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ArticleCategoryService extends BaseService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * All of them, in the order staff chose. The website counts only what it can show.
     *
     * @return Collection<int, ArticleCategory>
     */
    public function all(bool $countsLiveOnly = false): Collection
    {
        return ArticleCategory::query()
            ->withCount(['articles' => fn (Builder $query) => $query->when($countsLiveOnly, fn (Builder $query) => $query->whereNotNull('published_version_id'))])
            ->orderBy('position')
            ->orderBy('name')
            ->get();
    }

    /**
     * @param  array{name: string, slug: string, position?: int}  $data
     */
    public function create(Admin $actor, array $data): ArticleCategory
    {
        return $this->transaction(function () use ($actor, $data): ArticleCategory {
            $category = ArticleCategory::query()->create($data);
            $this->auditLogService->record(AuditEventEnum::ARTICLE_CATEGORY_CREATED, $category, newValues: $this->snapshot($category), actor: $actor);

            return $category->loadCount('articles');
        });
    }

    /**
     * @param  array{name?: string, slug?: string, position?: int}  $data
     */
    public function update(Admin $actor, ArticleCategory $category, array $data): ArticleCategory
    {
        return $this->transaction(function () use ($actor, $category, $data): ArticleCategory {
            $old = $this->snapshot($category);
            $category->fill($data);

            if ($category->isDirty()) {
                $category->save();
                $this->auditLogService->record(AuditEventEnum::ARTICLE_CATEGORY_UPDATED, $category, $old, $this->snapshot($category), actor: $actor);
            }

            return $category->loadCount('articles');
        });
    }

    public function delete(Admin $actor, ArticleCategory $category): void
    {
        $this->transaction(function () use ($actor, $category): void {
            ArticleCategory::query()->lockForUpdate()->findOrFail($category->getKey());

            if ($category->articles()->exists()) {
                throw new ApiException('This category has articles. Move them to another one first.', 422);
            }

            $titles = $category->contentVersions()->whereIn('status', ContentStatusEnum::current())->distinct()->limit(3)->pluck('title');

            if ($titles->isNotEmpty()) {
                throw new ApiException('This category is in use by: '.$titles->implode(', ').'.', 422);
            }

            $category->contentVersions()->detach();
            $this->auditLogService->record(AuditEventEnum::ARTICLE_CATEGORY_DELETED, $category, $this->snapshot($category), actor: $actor);
            $category->delete();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(ArticleCategory $category): array
    {
        return $category->only(['name', 'slug', 'position']);
    }
}
