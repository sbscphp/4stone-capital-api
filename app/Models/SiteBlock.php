<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Models\Concerns\HasContentVersions;
use App\Models\Contracts\Publishable;
use Database\Factories\SiteBlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Content the whole website shares, e.g. `header`. The website finds it by slug; what it holds is in
 * its versions.
 */
#[Fillable(['slug'])]
#[Hidden(['id', 'published_version_id'])]
#[RouteKey('uuid')]
class SiteBlock extends Model implements Publishable
{
    /** @use HasFactory<SiteBlockFactory> */
    use FlushesPublicContent, HasContentVersions, HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
