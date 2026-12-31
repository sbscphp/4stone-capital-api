<?php

namespace App\Notifications\Content;

use App\Models\Admin;
use App\Notifications\StaffNotification;

/**
 * Tells those who may approve a version that it waits for them.
 */
class ContentSubmittedNotification extends StaffNotification
{
    /**
     * @param  string  $contentType  PublishableTypeEnum value.
     */
    public function __construct(
        public readonly string $versionId,
        public readonly string $contentType,
        public readonly string $contentTitle,
        public readonly string $submittedBy,
    ) {
        parent::__construct();
    }

    public function databaseType(Admin $notifiable): string
    {
        return 'content.submitted';
    }

    protected function title(): string
    {
        return 'Content is waiting for your review';
    }

    protected function message(): string
    {
        return "{$this->submittedBy} submitted \"{$this->contentTitle}\" for review.";
    }

    protected function path(): string
    {
        return "/content-versions/{$this->versionId}";
    }

    protected function data(): array
    {
        return ['content_version_id' => $this->versionId, 'content_type' => $this->contentType];
    }
}
