<?php

namespace App\Models\Concerns;

use App\Enums\ContentStatusEnum;
use App\Models\ContentVersion;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Implements App\Models\Contracts\Publishable. Versions change only through ContentVersionService.
 */
trait HasContentVersions
{
    public function versions(): MorphMany
    {
        return $this->morphMany(ContentVersion::class, 'contentable');
    }

    /**
     * What the public site shows.
     */
    public function publishedVersion(): BelongsTo
    {
        return $this->belongsTo(ContentVersion::class, 'published_version_id');
    }

    /**
     * The one version being drafted, reviewed or waiting for its publish date.
     */
    public function workingVersion(): MorphOne
    {
        return $this->morphOne(ContentVersion::class, 'contentable')->whereIn('status', ContentStatusEnum::working());
    }

    public function latestVersion(): MorphOne
    {
        return $this->morphOne(ContentVersion::class, 'contentable')->latestOfMany('number');
    }

    public function isLive(): bool
    {
        return $this->published_version_id !== null;
    }

    public function onPublish(): void {}
}
