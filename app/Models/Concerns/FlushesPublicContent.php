<?php

namespace App\Models\Concerns;

use App\Services\Content\PublicContentCache;
use Illuminate\Support\Facades\DB;

/**
 * For models the public website shows. Drafts do not touch these models, so only changes visitors
 * can see drop the cache. A change made without model events (a bulk update, a seeder) must call
 * PublicContentCache::flush() itself.
 */
trait FlushesPublicContent
{
    public static function bootFlushesPublicContent(): void
    {
        $flush = function (self $model): void {
            if ($model->isShownToPublic()) {
                // After the commit, or a visitor could store the old content again.
                DB::afterCommit(fn () => app(PublicContentCache::class)->flush());
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    protected function isShownToPublic(): bool
    {
        return true;
    }
}
