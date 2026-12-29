<?php

namespace App\Services\Article;

use App\Enums\AuditEventEnum;
use App\Models\Admin;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\Content\ContentVersionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The research hub: how articles are filed. What they say goes through ContentVersionService.
 */
class ArticleService extends BaseService
{
    public function __construct(
        private readonly ContentVersionService $contentVersionService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{search?: string|null, category?: string|null, tag?: string|null, status?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Article>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->filtered($filters, 'latestVersion', ['title'])
            ->with(['category', 'latestVersion'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->whereHas('versions', fn (Builder $query) => $query->where('status', $status)));

        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['slug', 'created_at', 'updated_at', 'published_at'])->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * What the website lists, newest first. Dates filter on the one readers see.
     *
     * @param  array{search?: string|null, category?: string|null, tag?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Article>
     */
    public function paginatePublished(array $filters): LengthAwarePaginator
    {
        $query = $this->filtered($filters, 'publishedVersion', ['title', 'summary'])
            ->whereNotNull('published_version_id')
            ->with(['category', 'publishedVersion.coverImage']);

        $this->applyDateRange($query, $filters, 'published_at');
        $this->applySort($query, $filters, ['published_at'], '-published_at')->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array<string, mixed>  $data  Article columns, and content for the first draft.
     */
    public function create(Admin $actor, array $data): Article
    {
        return $this->transaction(function () use ($actor, $data): Article {
            $article = Article::query()->create($this->columns($data));
            $this->auditLogService->record(AuditEventEnum::ARTICLE_CREATED, $article, newValues: $this->snapshot($article), actor: $actor);
            $this->contentVersionService->saveDraft($actor, $article, $this->contentVersionService->contentOf($data));

            return $this->loadDetails($article);
        });
    }

    /**
     * Content goes to a draft; category, tags, author and date change at once.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Admin $actor, Article $article, array $data): Article
    {
        return $this->transaction(function () use ($actor, $article, $data): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->getKey());
            $old = $this->snapshot($article);
            $article->fill($this->columns($data));

            if ($article->isDirty('slug')) {
                $this->contentVersionService->ensureAddressCanChange($article);
            }

            if ($article->isDirty()) {
                $article->save();
                $this->auditLogService->record(AuditEventEnum::ARTICLE_UPDATED, $article, $old, $this->snapshot($article->unsetRelation('category')), actor: $actor);
            }

            $content = $this->contentVersionService->contentOf($data);

            if ($content !== []) {
                $this->contentVersionService->saveDraft($actor, $article, $content);
            }

            return $this->loadDetails($article);
        });
    }

    public function delete(Admin $actor, Article $article): void
    {
        $this->transaction(function () use ($actor, $article): void {
            $article = Article::query()->lockForUpdate()->findOrFail($article->getKey());
            $this->auditLogService->record(AuditEventEnum::ARTICLE_DELETED, $article, $this->snapshot($article), actor: $actor);
            $this->contentVersionService->retire($article);
            $article->delete();
        });
    }

    public function findPublished(string $slug): Article
    {
        return Article::query()->whereNotNull('published_version_id')->where('slug', $slug)->with(['category', 'publishedVersion.coverImage'])->firstOrFail();
    }

    public function loadDetails(Article $article): Article
    {
        return $article->load(['category', 'latestVersion', 'workingVersion.media', 'publishedVersion.media']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  string  $version  Relation whose text the search looks in.
     * @param  array<int, string>  $columns
     * @return Builder<Article>
     */
    private function filtered(array $filters, string $version, array $columns): Builder
    {
        return Article::query()
            ->when($filters['category'] ?? null, fn (Builder $query, string $slug) => $query->whereHas('category', fn (Builder $query) => $query->where('slug', $slug)))
            ->when($filters['tag'] ?? null, fn (Builder $query, string $tag) => $query->whereJsonContains('tags', self::normalizeTag($tag)))
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query
                ->whereHas($version, fn (Builder $query) => $this->applySearch($query, $search, $columns)));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(array $data): array
    {
        $columns = collect($data)->only(['slug', 'author_name'])->all();

        if (isset($data['category_id'])) {
            $columns['article_category_id'] = ArticleCategory::query()->where('uuid', $data['category_id'])->value('id');
        }

        if (array_key_exists('tags', $data)) {
            $columns['tags'] = array_values(array_unique(array_map(self::normalizeTag(...), $data['tags'] ?? [])));
        }

        if (isset($data['published_at'])) {
            $columns['published_at'] = Carbon::parse($data['published_at'])->setTimezone(config('app.timezone'));
        }

        return $columns;
    }

    /**
     * "Mutual  Funds" and "mutual funds" are one tag.
     */
    private static function normalizeTag(string $tag): string
    {
        return Str::lower(Str::squish($tag));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Article $article): array
    {
        return [
            ...$article->only(['slug', 'author_name', 'tags']),
            'category' => $article->category?->name,
            'published_at' => $article->published_at?->toIso8601String(),
        ];
    }
}
