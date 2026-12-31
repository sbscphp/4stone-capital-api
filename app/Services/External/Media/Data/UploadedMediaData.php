<?php

namespace App\Services\External\Media\Data;

final readonly class UploadedMediaData
{
    /**
     * @param  string  $retrievalId  path relative to the disk folder; store it, hand it to delete()
     * @param  string|null  $url  null for a private file; see CloudinaryService::temporaryUrl()
     * @param  string  $resourceType  image|video|raw
     */
    public function __construct(
        public string $retrievalId,
        public ?string $url,
        public string $title,
        public ?string $extension,
        public ?string $mimeType,
        public ?int $size,
        public string $resourceType,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'retrieval_id' => $this->retrievalId,
            'url' => $this->url,
            'title' => $this->title,
            'extension' => $this->extension,
            'mime_type' => $this->mimeType,
            'size' => $this->size,
            'resource_type' => $this->resourceType,
        ];
    }
}
