<?php

namespace Database\Factories;

use App\Enums\ProductStatusEnum;
use App\Enums\ProductTypeEnum;
use App\Enums\RiskLevelEnum;
use App\Models\Product;
use Database\Factories\Concerns\HasPublishedState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A product the SEC has not approved, without content.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    use HasPublishedState;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => fake()->unique()->slug(3),
            'name' => ucfirst(fake()->words(2, true)).' Fund',
            'type' => ProductTypeEnum::MUTUAL_FUND,
            'risk_level' => RiskLevelEnum::LOW,
            'min_investment' => 500000,
        ];
    }

    public function status(ProductStatusEnum $status): static
    {
        return $this->state(fn (): array => ['status' => $status, 'sec_approval_reference' => 'SEC/1', 'sec_approved_at' => '2026-12-01']);
    }
}
