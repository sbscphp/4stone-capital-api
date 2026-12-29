<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\ArticleCategory;
use Database\Factories\Concerns\HasPublishedState;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An article without content; use published() for one the public can see.
 *
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    use HasPublishedState;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'article_category_id' => ArticleCategory::factory(),
            'slug' => fake()->unique()->slug(3),
            'published_at' => now(),
        ];
    }
}
