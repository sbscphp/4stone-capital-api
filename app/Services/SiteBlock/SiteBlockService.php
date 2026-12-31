<?php

namespace App\Services\SiteBlock;

use App\Enums\AuditEventEnum;
use App\Models\Admin;
use App\Models\SiteBlock;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\Content\ContentVersionService;
use App\Services\Content\SectionResolver;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Content shared by the whole website, such as menus and contact details. The blocks themselves are here; their content and publishing are in ContentVersionService.
 */
class SiteBlockService extends BaseService
{
    public function __construct(
        private readonly ContentVersionService $contentVersionService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * `status` finds blocks with a version in that state, so a live block being redrafted is found by
     * both `published` and `draft`.
     *
     * @param  array{search?: string|null, status?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, SiteBlock>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? null;

        $query = SiteBlock::query()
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
     * @param  array{slug: string, title: string, sections?: array<int, array<string, mixed>>}  $data
     */
    public function create(Admin $actor, array $data): SiteBlock
    {
        return $this->transaction(function () use ($actor, $data): SiteBlock {
            $siteBlock = SiteBlock::query()->create(['slug' => $data['slug']]);
            $this->auditLogService->record(AuditEventEnum::SITE_BLOCK_CREATED, $siteBlock, newValues: ['slug' => $siteBlock->slug], actor: $actor);
            $this->contentVersionService->saveDraft($actor, $siteBlock, $data);

            return $this->loadDetails($siteBlock);
        });
    }

    /**
     * Content changes go to a draft; the slug changes at once.
     *
     * @param  array{slug?: string, title?: string, sections?: array<int, array<string, mixed>>}  $data
     */
    public function update(Admin $actor, SiteBlock $siteBlock, array $data): SiteBlock
    {
        return $this->transaction(function () use ($actor, $siteBlock, $data): SiteBlock {
            $siteBlock = SiteBlock::query()->lockForUpdate()->findOrFail($siteBlock->getKey());
            $old = $siteBlock->slug;

            if (isset($data['slug']) && $data['slug'] !== $old) {
                $this->contentVersionService->ensureAddressCanChange($siteBlock);
                $siteBlock->update(['slug' => $data['slug']]);
                $this->auditLogService->record(AuditEventEnum::SITE_BLOCK_UPDATED, $siteBlock, ['slug' => $old], ['slug' => $siteBlock->slug], actor: $actor);
            }

            $content = $this->contentVersionService->contentOf($data);

            if ($content !== []) {
                $this->contentVersionService->saveDraft($actor, $siteBlock, $content);
            }

            return $this->loadDetails($siteBlock);
        });
    }

    public function delete(Admin $actor, SiteBlock $siteBlock): void
    {
        $this->transaction(function () use ($actor, $siteBlock): void {
            $siteBlock = SiteBlock::query()->lockForUpdate()->findOrFail($siteBlock->getKey());
            $this->auditLogService->record(AuditEventEnum::SITE_BLOCK_DELETED, $siteBlock, ['slug' => $siteBlock->slug], actor: $actor);
            $this->contentVersionService->retire($siteBlock);
            $siteBlock->delete();
        });
    }

    /**
     * With everything SectionResolver needs, so resolving them all takes no further queries.
     *
     * @return Collection<int, SiteBlock>
     */
    public function published(): Collection
    {
        return SiteBlock::query()
            ->whereNotNull('published_version_id')
            ->with(array_map(fn (string $relation): string => "publishedVersion.{$relation}", SectionResolver::relations()))
            ->orderBy('slug')
            ->get();
    }

    public function loadDetails(SiteBlock $siteBlock): SiteBlock
    {
        return $siteBlock->load(['latestVersion', 'workingVersion.media', 'publishedVersion.media']);
    }
}
