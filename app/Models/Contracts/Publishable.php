<?php

namespace App\Models\Contracts;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * A model whose content lives in versions. Implement it with the HasContentVersions trait and a
 * `published_version_id` and `slug` column, and add the model to PublishableTypeEnum.
 */
interface Publishable
{
    public function versions(): MorphMany;

    public function publishedVersion(): BelongsTo;

    public function workingVersion(): MorphOne;

    public function latestVersion(): MorphOne;

    public function isLive(): bool;

    /**
     * Called just before the model is saved with a new live version. Set columns here if it matters.
     */
    public function onPublish(): void;
}
