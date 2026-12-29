<?php

namespace Database\Seeders;

use App\Models\ArticleCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The categories the client named. Safe to run on every deploy: it does nothing once there are any.
 */
class ArticleCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        if (ArticleCategory::query()->exists()) {
            return;
        }

        foreach (['Research reports', 'Newsletters', 'Fact sheets', 'Investment advice', 'Financial literacy'] as $position => $name) {
            ArticleCategory::query()->create(['name' => $name, 'slug' => Str::slug($name), 'position' => $position]);
        }
    }
}
