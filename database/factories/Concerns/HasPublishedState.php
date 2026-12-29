<?php

namespace Database\Factories\Concerns;

use App\Enums\ContentStatusEnum;
use App\Models\Contracts\Publishable;
use Illuminate\Database\Eloquent\Model;

/**
 * For factories of Publishable models.
 */
trait HasPublishedState
{
    /**
     * With a live version, so the website shows it.
     */
    public function published(string $title = 'Published title'): static
    {
        return $this->afterCreating(function (Model&Publishable $content) use ($title): void {
            $version = $content->versions()->create([
                'number' => 1,
                'title' => $title,
                'sections' => [],
                'contributor_ids' => [],
                'status' => ContentStatusEnum::PUBLISHED,
                'published_at' => now(),
            ]);
            $content->forceFill(['published_version_id' => $version->getKey()])->save();
        });
    }
}
