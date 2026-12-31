<?php

namespace App\Services\Page;

use App\Enums\AuditEventEnum;
use App\Models\Admin;
use App\Models\Page;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\Content\ContentVersionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Website pages: their address and existence. Content and publishing are in ContentVersionService.
 */
class PageService extends BaseService
{
    public function __construct(
        private readonly ContentVersionService $contentVersionService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * `status` finds pages with a version in that state, so a live page being redrafted is found by
     * both `published` and `draft`.
     *
     * @param  array{search?: string|null, status?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Page>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        $query = Page::query()
            ->with('latestVersion')
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->whereHas('versions', fn (Builder $query) => $query->where('status', $status)))
            ->when($search, fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $this->applySearch($query, $search, ['slug']))
                ->orWhereHas('latestVersion', fn (Builder $query) => $this->applySearch($query, $search, ['title']))));

        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['slug', 'created_at', 'updated_at'])->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array{slug: string, title: string, summary?: string|null, cover_image_id?: string|null, seo?: array<string, mixed>|null, sections?: array<int, array<string, mixed>>}  $data
     */
    public function create(Admin $actor, array $data): Page
    {
        return $this->transaction(function () use ($actor, $data): Page {
            $page = Page::query()->create(['slug' => $data['slug']]);
            $this->auditLogService->record(AuditEventEnum::PAGE_CREATED, $page, newValues: ['slug' => $page->slug], actor: $actor);
            $this->contentVersionService->saveDraft($actor, $page, $data);

            return $this->loadDetails($page);
        });
    }

    /**
     * Content changes go to a draft; the address changes at once.
     *
     * @param  array{slug?: string, title?: string, summary?: string|null, cover_image_id?: string|null, seo?: array<string, mixed>|null, sections?: array<int, array<string, mixed>>}  $data
     */
    public function update(Admin $actor, Page $page, array $data): Page
    {
        return $this->transaction(function () use ($actor, $page, $data): Page {
            $page = Page::query()->lockForUpdate()->findOrFail($page->getKey());
            $old = $page->slug;

            if (isset($data['slug']) && $data['slug'] !== $old) {
                $this->contentVersionService->ensureAddressCanChange($page);
                $page->update(['slug' => $data['slug']]);
                $this->auditLogService->record(AuditEventEnum::PAGE_UPDATED, $page, ['slug' => $old], ['slug' => $page->slug], actor: $actor);
            }

            $content = $this->contentVersionService->contentOf($data);

            if ($content !== []) {
                $this->contentVersionService->saveDraft($actor, $page, $content);
            }

            return $this->loadDetails($page);
        });
    }

    public function delete(Admin $actor, Page $page): void
    {
        $this->transaction(function () use ($actor, $page): void {
            $page = Page::query()->lockForUpdate()->findOrFail($page->getKey());
            $this->auditLogService->record(AuditEventEnum::PAGE_DELETED, $page, ['slug' => $page->slug], actor: $actor);
            $this->contentVersionService->retire($page);
            $page->delete();
        });
    }

    /**
     * Every page the public can open, e.g. for the sitemap.
     *
     * @param  array{search?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Page>
     */
    public function paginatePublished(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        $query = Page::query()
            ->whereNotNull('published_version_id')
            ->with('publishedVersion.coverImage')
            ->when($search, fn (Builder $query) => $query->whereHas('publishedVersion', fn (Builder $query) => $this->applySearch($query, $search, ['title', 'summary'])));

        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['slug', 'created_at'], 'slug');

        return $this->paginateQuery($query, $filters);
    }

    public function findPublished(string $slug): Page
    {
        return Page::query()->whereNotNull('published_version_id')->where('slug', $slug)->with('publishedVersion')->firstOrFail();
    }

    public function loadDetails(Page $page): Page
    {
        return $page->load(['latestVersion', 'workingVersion.media', 'publishedVersion.media']);
    }
}
