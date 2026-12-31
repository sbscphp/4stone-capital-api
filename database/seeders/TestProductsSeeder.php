<?php

namespace Database\Seeders;

use App\Enums\ProductStatusEnum;
use App\Enums\ProductTypeEnum;
use App\Enums\RiskLevelEnum;
use App\Models\Product;
use App\Services\Content\PublicContentCache;
use Illuminate\Database\Seeder;

/**
 * One made-up product of each type, live in the catalogue: one open for investment, one still
 * waiting for SEC approval. Safe to run again. Never runs in production, where customers would see
 * them.
 */
class TestProductsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Test products are not for production.');

            return;
        }

        $this->seedProduct([
            'slug' => 'test-mutual-fund',
            'name' => 'Test Mutual Fund',
            'type' => ProductTypeEnum::MUTUAL_FUND,
            'risk_level' => RiskLevelEnum::LOW,
            'min_investment' => 500000,
            'status' => ProductStatusEnum::OPEN,
            'sec_approval_reference' => 'TEST-ONLY',
            'sec_approved_at' => '2026-12-01',
            'position' => 1,
        ], 'A made-up fund that is open for investment.');

        $this->seedProduct([
            'slug' => 'test-discretionary-mandate',
            'name' => 'Test Discretionary Mandate',
            'type' => ProductTypeEnum::DISCRETIONARY_MANDATE,
            'risk_level' => RiskLevelEnum::MODERATE,
            'min_investment' => 1000000000,
            'status' => ProductStatusEnum::DRAFT,
            'position' => 2,
        ], 'A made-up mandate that is not approved yet.');

        // db:seed runs without model events, which would otherwise do this.
        app(PublicContentCache::class)->flush();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedProduct(array $attributes, string $summary): void
    {
        if (Product::query()->where('slug', $attributes['slug'])->exists()) {
            return;
        }

        $product = Product::factory()->published($attributes['name'])->create($attributes);
        $product->publishedVersion()->update(['summary' => $summary]);
    }
}
