<?php

namespace App\Services\Media;

use App\Enums\AuditEventEnum;
use App\Enums\ContentStatusEnum;
use App\Enums\MediaKindEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Media;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\External\Media\CloudinaryService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Files of admins and customers, whatever they are for. Other modules link to a file by its id.
 */
class MediaService extends BaseService
{
    public function __construct(
        private readonly CloudinaryService $cloudinaryService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array{search?: string|null, kind?: string|null, context?: string|null, is_public?: bool|string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Media>
     */
    public function paginate(Admin|Customer $actor, array $filters): LengthAwarePaginator
    {
        $query = Media::query()
            ->visibleTo($actor)
            ->with('uploader')
            ->when($filters['kind'] ?? null, fn(Builder $query, string $kind) => $query->where('kind', $kind))
            ->when($filters['context'] ?? null, fn(Builder $query, string $context) => $query->where('context', $context))
            ->when(isset($filters['is_public']), fn(Builder $query) => $query->where('is_public', filter_var($filters['is_public'], FILTER_VALIDATE_BOOLEAN)));

        $this->applySearch($query, $filters['search'] ?? null, ['title', 'alt_text']);
        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['title', 'size', 'created_at'])->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array{is_public?: bool|int|string, title?: string|null, alt_text?: string|null, context?: string|null}  $data
     */
    public function upload(Admin|Customer $actor, UploadedFile $file, array $data = []): Media
    {
        $kind = MediaKindEnum::fromMimeType($file->getMimeType());

        if ($kind === null) {
            throw new ApiException('This type of file is not accepted.', 422);
        }

        $isPublic = (bool) ($data['is_public'] ?? false);
        [$width, $height] = $kind === MediaKindEnum::IMAGE ? (@getimagesize($file->getRealPath()) ?: [null, null]) : [null, null];
        $uploaded = $isPublic
            ? $this->cloudinaryService->upload($file, config('media.directories.public'))
            : $this->cloudinaryService->uploadPrivate($file, config('media.directories.private'));

        $media = new Media([
            'is_public' => $isPublic,
            'context' => $data['context'] ?? null,
            'kind' => $kind,
            'title' => $data['title'] ?? mb_substr($uploaded->title, 0, 255),
            'alt_text' => $data['alt_text'] ?? null,
            'retrieval_id' => $uploaded->retrievalId,
            'url' => $uploaded->url,
            'mime_type' => $uploaded->mimeType,
            'size' => $uploaded->size,
            'width' => $width,
            'height' => $height,
        ]);

        try {
            return $this->transaction(function () use ($actor, $media): Media {
                $media->uploader()->associate($actor)->save();
                $this->auditLogService->record(AuditEventEnum::MEDIA_UPLOADED, $media, newValues: $this->snapshot($media), actor: $actor);

                return $media;
            });
        } catch (Throwable $exception) {
            // Nothing points to the stored file now, so nobody could ever remove it.
            rescue(fn() => $this->deleteStored($media));

            throw $exception;
        }
    }

    /**
     * A change to a website file shows at once wherever it is used, live pages included.
     *
     * @param  array{title?: string, alt_text?: string|null, context?: string|null}  $data
     */
    public function update(Admin|Customer $actor, Media $media, array $data): Media
    {
        $this->ensureMayChange($actor, $media);

        return $this->transaction(function () use ($actor, $media, $data): Media {
            $old = $this->snapshot($media);
            $media->fill($data);

            if ($media->isDirty()) {
                $media->save();
                $this->auditLogService->record(AuditEventEnum::MEDIA_UPDATED, $media, $old, $this->snapshot($media), actor: $actor);
            }

            return $media->load('uploader');
        });
    }

    /**
     * Refused while a live version, or one in progress, uses the file. Archived versions lose it.
     */
    public function delete(Admin|Customer $actor, Media $media): void
    {
        $this->ensureMayChange($actor, $media);

        $this->transaction(function () use ($actor, $media): void {
            Media::query()->lockForUpdate()->findOrFail($media->getKey());
            $titles = $media->contentVersions()->whereIn('status', ContentStatusEnum::current())->distinct()->limit(3)->pluck('title');

            if ($titles->isNotEmpty()) {
                throw new ApiException('This file is in use by: ' . $titles->implode(', ') . '.', 422);
            }

            $this->auditLogService->record(AuditEventEnum::MEDIA_DELETED, $media, $this->snapshot($media), actor: $actor);
            $media->contentVersions()->detach();
            $media->delete();
        });

        // The file is no longer listed anywhere; if this fails it is reported, not shown to the user.
        rescue(fn() => $this->deleteStored($media));
    }

    /**
     * The address to open a file with. Each link to a private file is audited, as its viewing.
     *
     * @return array{url: string, expires_at: CarbonInterface|null}
     */
    public function downloadLink(Admin|Customer $actor, Media $media): array
    {
        if ($media->is_public) {
            return ['url' => $media->url, 'expires_at' => null];
        }

        $expiresAt = now()->addMinutes((int) config('media.link_minutes'));
        $this->auditLogService->record(AuditEventEnum::MEDIA_ACCESSED, $media, actor: $actor);

        return ['url' => $this->cloudinaryService->temporaryUrl($media->retrieval_id, $media->mime_type, $expiresAt), 'expires_at' => $expiresAt];
    }

    /**
     * Here as well as in MediaPolicy, which super admins skip: evidence a customer sent must not be
     * changed or removed by staff.
     */
    private function ensureMayChange(Admin|Customer $actor, Media $media): void
    {
        if (! $media->isInLibrary() && ! $media->isUploadedBy($actor)) {
            throw new ApiException('Only the person who uploaded this file can change it.', 403);
        }
    }

    private function deleteStored(Media $media): bool
    {
        return $media->is_public
            ? $this->cloudinaryService->delete($media->retrieval_id)
            : $this->cloudinaryService->deletePrivate($media->retrieval_id, $media->mime_type);
    }

    /**
     * Without the title of a private file: people name such files after themselves.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Media $media): array
    {
        return [
            'kind' => $media->kind->value,
            ...$media->only(['is_public', 'context', 'mime_type', 'size']),
            ...($media->is_public ? $media->only(['title', 'alt_text', 'url']) : []),
        ];
    }
}
