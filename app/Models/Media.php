<?php

namespace App\Models;

use App\Enums\MediaKindEnum;
use App\Enums\MediaPurposeEnum;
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
 * A file uploaded by an admin or a customer. `purpose` decides who may see it (MediaPolicy). `url` is
 * stored because looking it up calls Cloudinary; private files have none.
 */
#[Fillable(['purpose', 'kind', 'title', 'alt_text', 'retrieval_id', 'url', 'mime_type', 'size', 'width', 'height'])]
#[Hidden(['id', 'uploader_type', 'uploader_id', 'retrieval_id'])]
#[RouteKey('uuid')]
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory, HasUuids;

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
            'purpose' => MediaPurposeEnum::class,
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

    /**
     * Website files. Anything that puts media on the website must use this, or a customer's
     * document could be published by its id.
     */
    #[Scope]
    protected function library(Builder $query): void
    {
        $query->where('purpose', MediaPurposeEnum::CONTENT);
    }

    /**
     * Staff list the website library; customers list the documents they sent.
     */
    #[Scope]
    protected function visibleTo(Builder $query, Admin|Customer $actor): void
    {
        if ($actor instanceof Admin) {
            $query->library();

            return;
        }

        $query->where('purpose', MediaPurposeEnum::ONBOARDING_DOCUMENT)
            ->where('uploader_type', $actor->getMorphClass())
            ->where('uploader_id', $actor->getKey());
    }

    public function contentVersions(): MorphToMany
    {
        return $this->morphToMany(ContentVersion::class, 'usable', 'content_usages');
    }
}
