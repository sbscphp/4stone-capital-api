<?php

namespace App\Services\Product;

use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\ProductStatusEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Product;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\Content\ContentVersionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Investment products: their terms, and the steps from SEC approval to open and closed. What the
 * website says about them goes through ContentVersionService like any other content.
 */
class ProductService extends BaseService
{
    /** What the SEC approved. Changing these later needs the launch permission. */
    private const TERMS = ['type', 'risk_level', 'min_investment', 'currency'];

    public function __construct(
        private readonly ContentVersionService $contentVersionService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{search?: string|null, type?: string|null, risk_level?: string|null, status?: string|null, content_status?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = $this->filtered($filters)
            ->with('latestVersion')
            ->when($filters['content_status'] ?? null, fn (Builder $query, string $status) => $query->whereHas('versions', fn (Builder $query) => $query->where('status', $status)));

        $this->applySearch($query, $filters['search'] ?? null, ['name', 'slug', 'erp_code']);

        return $this->paginateQuery($query, $filters);
    }

    /**
     * What the website lists.
     *
     * @param  array{search?: string|null, type?: string|null, risk_level?: string|null, status?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginatePublished(array $filters): LengthAwarePaginator
    {
        $query = $this->filtered($filters)->whereNotNull('published_version_id')->with('publishedVersion.coverImage');
        $this->applySearch($query, $filters['search'] ?? null, ['name']);

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array<string, mixed>  $data  Product columns, and content for the first draft. The title defaults to the name.
     */
    public function create(Admin $actor, array $data): Product
    {
        return $this->transaction(function () use ($actor, $data): Product {
            $product = Product::query()->create($this->columns($data));
            $this->auditLogService->record(AuditEventEnum::PRODUCT_CREATED, $product, newValues: $this->snapshot($product), actor: $actor);
            $this->contentVersionService->saveDraft($actor, $product, ['title' => $product->name, ...$this->contentVersionService->contentOf($data)]);

            return $this->loadDetails($product);
        });
    }

    /**
     * Content goes to a draft; the product's own columns change at once.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Admin $actor, Product $product, array $data): Product
    {
        return $this->transaction(function () use ($actor, $product, $data): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());
            $old = $this->snapshot($product);
            $product->fill($this->columns($data));

            if ($product->isDirty('slug')) {
                $this->contentVersionService->ensureAddressCanChange($product);
            }

            if ($product->status !== ProductStatusEnum::DRAFT && $product->isDirty(self::TERMS) && $actor->cannot(PermissionEnum::PRODUCTS_LAUNCH->value)) {
                throw new ApiException('The SEC has approved this product, so you cannot change its type, risk level, minimum investment or currency.', 403);
            }

            if ($product->isDirty()) {
                $product->save();
                $this->auditLogService->record(AuditEventEnum::PRODUCT_UPDATED, $product, $old, $this->snapshot($product), actor: $actor);
            }

            $content = $this->contentVersionService->contentOf($data);

            if ($content !== []) {
                $this->contentVersionService->saveDraft($actor, $product, $content);
            }

            return $this->loadDetails($product);
        });
    }

    /**
     * Only before SEC approval. After that customers may hold the product, so it is closed instead.
     */
    public function delete(Admin $actor, Product $product): void
    {
        $this->transaction(function () use ($actor, $product): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            if ($product->status !== ProductStatusEnum::DRAFT) {
                throw new ApiException('An approved product cannot be deleted. Close it instead.', 422);
            }

            $this->auditLogService->record(AuditEventEnum::PRODUCT_DELETED, $product, $this->snapshot($product), actor: $actor);
            $this->contentVersionService->retire($product);
            $product->update(['erp_code' => null]);
            $product->delete();
        });
    }

    /**
     * @param  array{sec_approval_reference: string, sec_approved_at: string}  $approval
     */
    public function approve(Admin $actor, Product $product, array $approval): Product
    {
        return $this->moveTo($actor, $product, ProductStatusEnum::APPROVED, AuditEventEnum::PRODUCT_APPROVED, $approval);
    }

    /**
     * The launch switch: from now on customers may invest.
     */
    public function open(Admin $actor, Product $product): Product
    {
        return $this->moveTo($actor, $product, ProductStatusEnum::OPEN, AuditEventEnum::PRODUCT_OPENED);
    }

    public function close(Admin $actor, Product $product): Product
    {
        return $this->moveTo($actor, $product, ProductStatusEnum::CLOSED, AuditEventEnum::PRODUCT_CLOSED);
    }

    public function findPublished(string $slug): Product
    {
        return Product::query()->whereNotNull('published_version_id')->where('slug', $slug)->with('publishedVersion.coverImage')->firstOrFail();
    }

    public function loadDetails(Product $product): Product
    {
        return $product->load(['latestVersion', 'workingVersion.media', 'publishedVersion.media']);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function moveTo(Admin $actor, Product $product, ProductStatusEnum $status, AuditEventEnum $event, array $changes = []): Product
    {
        return $this->transaction(function () use ($actor, $product, $status, $event, $changes): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            if (! $product->status->canTransitionTo($status)) {
                throw new ApiException("A product that is {$product->status->value} cannot become {$status->value}.", 422);
            }

            $old = $this->snapshot($product);
            $product->update([...$changes, 'status' => $status]);
            $this->auditLogService->record($event, $product, $old, $this->snapshot($product), actor: $actor);

            return $this->loadDetails($product);
        });
    }

    /**
     * In the order staff chose, unless sorted.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    private function filtered(array $filters): Builder
    {
        $query = Product::query();

        foreach (['type', 'risk_level', 'status'] as $column) {
            $query->when($filters[$column] ?? null, fn (Builder $query, string $value) => $query->where($column, $value));
        }

        $this->applyDateRange($query, $filters);

        return $this->applySort($query, $filters, ['name', 'min_investment', 'created_at', 'position'], 'position')->orderBy('id');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(array $data): array
    {
        return collect($data)->only(['slug', 'name', 'erp_code', 'position', ...self::TERMS])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Product $product): array
    {
        return collect($product->attributesToArray())
            ->only(['slug', 'name', 'erp_code', 'position', 'status', 'sec_approval_reference', 'sec_approved_at', ...self::TERMS])
            ->all();
    }
}
