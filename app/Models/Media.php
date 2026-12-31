<?php

namespace App\Models;

use App\Enums\MediaKindEnum;
use App\Models\Concerns\FlushesPublicContent;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * A file uploaded by an admin or a customer. Who may see it is in MediaPolicy. `url`
 * is stored because looking it up calls Cloudinary; private files have none.
 */
#[Fillable(['is_public', 'context', 'kind', 'title', 'alt_text', 'retrieval_id', 'url', 'mime_type', 'size', 'width', 'height'])]
#[Hidden(['id', 'uploader_type', 'uploader_id', 'retrieval_id'])]
#[RouteKey('uuid')]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use FlushesPublicContent, HasFactory, HasUuids;

    protected $table = 'media';

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'kind' => MediaKindEnum::class,
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * An admin or a customer, also after they have left.
     */
    public function uploader(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function isUploadedBy(Admin|Customer $account): bool
    {
        return $this->uploader_type === $account->getMorphClass() && $this->uploader_id === $account->getKey();
    }

    public function isFromCustomer(): bool
    {
        return $this->uploader_type === (new Customer)->getMorphClass();
    }

    /**
     * Whether staff may put it on the website; the same test as library().
     */
    public function isInLibrary(): bool
    {
        return $this->is_public && $this->uploader_type === (new Admin)->getMorphClass();
    }

    /**
     * A new file is not used anywhere yet, and personal files never are.
     */
    protected function isShownToPublic(): bool
    {
        return ! $this->wasRecentlyCreated && $this->isInLibrary();
    }

    /**
     * Public files of staff. Anything that puts media on the website must use this, or a customer's
     * file could be published by its id.
     */
    #[Scope]
    protected function library(Builder $query): void
    {
        $query->where('is_public', true)->where('uploader_type', (new Admin)->getMorphClass());
    }

    /**
     * Everyone lists their own files; staff also see the library.
     */
    #[Scope]
    protected function visibleTo(Builder $query, Admin|Customer $actor): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereMorphedTo('uploader', $actor)
            ->when($actor instanceof Admin, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->library())));
    }

    public function contentVersions(): MorphToMany
    {
        return $this->morphToMany(ContentVersion::class, 'usable', 'content_usages');
    }
}
