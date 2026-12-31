<?php

namespace Database\Factories;

use App\Models\Page;
use Database\Factories\Concerns\HasPublishedState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A page without content; use published() for one the public can see.
 *
 * @extends Factory<Page>
 */
class PageFactory extends Factory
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
