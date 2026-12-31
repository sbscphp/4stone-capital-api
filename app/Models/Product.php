<?php

namespace App\Models;

use App\Enums\ProductStatusEnum;
use App\Enums\ProductTypeEnum;
use App\Enums\RiskLevelEnum;
use App\Models\Concerns\FlushesPublicContent;
use App\Models\Concerns\HasContentVersions;
use App\Models\Contracts\Publishable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something customers invest in. Portfolio holdings will belong to it, matched to the ERP by
 * `erp_code`. `status` says whether it takes money; whether the website shows it is up to its
 * published version.
 */
#[Fillable(['slug', 'name', 'erp_code', 'type', 'risk_level', 'min_investment', 'currency', 'sec_approval_reference', 'sec_approved_at', 'status', 'position'])]
#[Hidden(['id', 'published_version_id'])]
#[RouteKey('uuid')]
class Product extends Model implements Publishable
{
    /** @use HasFactory<ProductFactory> */
    use FlushesPublicContent, HasContentVersions, HasFactory, HasUuids, SoftDeletes;

    /**
     * Mirrors the column defaults, so a new product has them before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'draft', 'currency' => 'NGN', 'position' => 0];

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
            'type' => ProductTypeEnum::class,
            'risk_level' => RiskLevelEnum::class,
            'min_investment' => 'integer', // kobo
            'sec_approved_at' => 'date:Y-m-d',
            'status' => ProductStatusEnum::class,
            'position' => 'integer',
        ];
    }

    /**
     * Until it opens, people can only ask to be told when it does.
     */
    public function isWaitlistOpen(): bool
    {
        return in_array($this->status, [ProductStatusEnum::DRAFT, ProductStatusEnum::APPROVED], true);
    }

    /**
     * Check this before taking a subscription.
     */
    public function isOpenForSubscription(): bool
    {
        return $this->status === ProductStatusEnum::OPEN;
    }
}
