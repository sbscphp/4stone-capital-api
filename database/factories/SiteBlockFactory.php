<?php

namespace Database\Factories;

use App\Models\SiteBlock;
use Database\Factories\Concerns\HasPublishedState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A block without content; use published() for one the public can see.
 *
 * @extends Factory<SiteBlock>
 */
class SiteBlockFactory extends Factory
{
    use HasPublishedState;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['slug' => fake()->unique()->slug(3)];
    }
}
