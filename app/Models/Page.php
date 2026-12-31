<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Models\Concerns\HasContentVersions;
use App\Models\Contracts\Publishable;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A website page. Only its address is here; what it shows is in its versions.
 */
#[Fillable(['slug'])]
#[Hidden(['id', 'published_version_id'])]
#[RouteKey('uuid')]
class Page extends Model implements Publishable
{
    /** @use HasFactory<PageFactory> */
    use FlushesPublicContent, HasContentVersions, HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
}
