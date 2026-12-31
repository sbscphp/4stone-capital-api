<?php

namespace App\Notifications\Content;

use App\Models\Admin;
use App\Notifications\StaffNotification;

/**
 * Tells whoever submitted a version that the reviewer sent it back, and why.
 */
class ContentChangesRequestedNotification extends StaffNotification
{
    /**
     * @param  string  $contentType  PublishableTypeEnum value.
     */
    public function __construct(
        public readonly string $versionId,
        public readonly string $contentType,
        public readonly string $contentTitle,
        public readonly string $reviewedBy,
        public readonly string $note,
    ) {
        parent::__construct();
    }

    public function databaseType(Admin $notifiable): string
    {
        return 'content.changes_requested';
    }

    protected function title(): string
    {
        return 'Changes were requested on your content';
    }

    protected function message(): string
    {
        return "{$this->reviewedBy} asked for changes to \"{$this->contentTitle}\": {$this->note}";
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
