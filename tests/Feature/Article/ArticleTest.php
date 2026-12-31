<?php

use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Media;
use App\Models\SectionType;
use Database\Seeders\ArticleCategoriesSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['content.approval_required' => false]);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->category = ArticleCategory::factory()->create(['name' => 'Newsletters', 'slug' => 'newsletters']);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(), ['*']);
});

function saveArticle(array $data = [])
{
    return test()->postJson('api/v1/admin/articles', ['slug' => 'december-letter', 'title' => 'December letter', 'category_id' => test()->category->uuid, ...$data]);
}

function publishVersion(?string $version): void
{
    test()->postJson("api/v1/admin/content-versions/{$version}/publish")->assertOk();
}

it('publishes an article to read online and download', function () {
    SectionType::factory()->create(['key' => 'text']);
    $pdf = Media::factory()->document()->create();
    $article = saveArticle([
        'summary' => 'The year in review', 'author_name' => 'Ada Obi', 'tags' => ['Mutual  Funds', 'mutual funds', 'NGX'],
        'document_id' => $pdf->uuid, 'sections' => [['type' => 'text', 'data' => ['heading' => 'Hello']]],
    ])->assertCreated()->assertJsonPath('data.tags', ['mutual funds', 'ngx'])->assertJsonPath('data.category.slug', 'newsletters');
    $this->getJson('api/v1/articles/december-letter')->assertNotFound();
    publishVersion($article->json('data.working_version.id'));

    $this->getJson('api/v1/articles')->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.title', 'December letter')->assertJsonPath('data.0.author_name', 'Ada Obi')->assertJsonPath('data.0.category.name', 'Newsletters')
        ->assertJsonMissingPath('data.0.sections');
    $this->getJson('api/v1/articles/december-letter')->assertOk()
        ->assertJsonPath('data.document.url', $pdf->url)->assertJsonPath('data.sections.0.data.heading', 'Hello');
    $this->deleteJson("api/v1/admin/media/{$pdf->uuid}")->assertUnprocessable();
});

it('offers the PDF only while downloads are on, and that too goes through a version', function () {
    $pdf = Media::factory()->document()->create();
    $article = saveArticle(['document_id' => $pdf->uuid]);
    publishVersion($article->json('data.working_version.id'));

    $draft = $this->patchJson("api/v1/admin/articles/{$article->json('data.id')}", ['is_downloadable' => false])->assertOk()->json('data.working_version.id');
    $this->getJson('api/v1/articles/december-letter')->assertJsonPath('data.document.id', $pdf->uuid);
    publishVersion($draft);
    $this->getJson('api/v1/articles/december-letter')->assertJsonPath('data.document', null);
});

it('keeps the first publish date through later versions, unless staff set one', function () {
    $this->travelTo(Date::parse('2027-01-10 09:00:00', 'UTC'));
    $article = saveArticle();
    publishVersion($article->json('data.working_version.id'));
    $uri = "api/v1/admin/articles/{$article->json('data.id')}";

    $this->travelTo(Date::parse('2027-02-01 09:00:00', 'UTC'));
    publishVersion($this->patchJson($uri, ['title' => 'Corrected'])->json('data.working_version.id'));
    $this->getJson('api/v1/articles/december-letter')->assertJsonPath('data.title', 'Corrected')
        ->assertJsonPath('data.published_at', '2027-01-10T09:00:00.000000Z')->assertJsonPath('data.updated_at', '2027-02-01T09:00:00.000000Z');

    $this->patchJson($uri, ['published_at' => '2027-03-01'])->assertJsonValidationErrors('published_at');
    $this->patchJson($uri, ['published_at' => '2020-05-01T10:00:00+01:00'])->assertOk()->assertJsonPath('data.published_at', '2020-05-01T09:00:00.000000Z');
});

it('filters and sorts the hub', function () {
    $other = ArticleCategory::factory()->create(['slug' => 'research']);
    Article::factory()->published('Old bonds')->for($this->category, 'category')->create(['tags' => ['bonds'], 'published_at' => '2026-01-05']);
    Article::factory()->published('New equities')->for($other, 'category')->create(['tags' => ['equities'], 'published_at' => '2026-06-05']);
    Article::factory()->for($other, 'category')->create(['tags' => ['bonds']]);

    expect($this->getJson('api/v1/articles')->json('data.*.title'))->toBe(['New equities', 'Old bonds'])
        ->and($this->getJson('api/v1/articles?sort=published_at')->json('data.*.title'))->toBe(['Old bonds', 'New equities'])
        ->and($this->getJson('api/v1/articles?category=research')->json('data.*.title'))->toBe(['New equities'])
        ->and($this->getJson('api/v1/articles?tag=Bonds')->json('data.*.title'))->toBe(['Old bonds'])
        ->and($this->getJson('api/v1/articles?search=equit')->json('data.*.title'))->toBe(['New equities'])
        ->and($this->getJson('api/v1/articles?to=2026-02-01')->json('data.*.title'))->toBe(['Old bonds'])
        ->and($this->getJson('api/v1/articles?category=nope')->assertOk()->json('data'))->toBe([]);
    $this->getJson('api/v1/admin/articles?tag=bonds')->assertJsonPath('meta.total', 2);

    $counts = array_column($this->getJson('api/v1/article-categories')->json('data'), 'articles_count', 'slug');
    expect($counts)->toEqual(['newsletters' => 1, 'research' => 1]);
});

it('does not search text that is not published', function () {
    $article = saveArticle();
    publishVersion($article->json('data.working_version.id'));
    $this->patchJson("api/v1/admin/articles/{$article->json('data.id')}", ['title' => 'Secret merger'])->assertOk();

    $this->getJson('api/v1/articles?search=merger')->assertJsonPath('meta.total', 0);
    $this->getJson('api/v1/admin/articles?search=merger')->assertJsonPath('meta.total', 1);
});

it('rejects invalid input', function (array $data, string $field) {
    Media::factory()->create(['uuid' => '01900000-0000-7000-8000-000000000001']);

    saveArticle($data)->assertJsonValidationErrors($field);
})->with([
    'no category' => [['category_id' => null], 'category_id'],
    'unknown category' => [['category_id' => '01900000-0000-7000-8000-000000000009'], 'category_id'],
    'image as the PDF' => [['document_id' => '01900000-0000-7000-8000-000000000001'], 'document_id'],
    'tag that is not text' => [['tags' => [['a']]], 'tags.0'],
]);

it('manages categories, but keeps one that has articles', function () {
    $id = $this->postJson('api/v1/admin/article-categories', ['name' => 'Podcasts', 'slug' => 'podcasts', 'position' => 3])->assertCreated()->assertJsonPath('data.articles_count', 0)->json('data.id');
    $this->patchJson("api/v1/admin/article-categories/{$id}", ['name' => 'Newsletters'])->assertJsonValidationErrors('name');
    $this->patchJson("api/v1/admin/article-categories/{$id}", ['name' => 'Audio'])->assertOk()->assertJsonPath('data.slug', 'podcasts');
    $this->deleteJson("api/v1/admin/article-categories/{$id}")->assertOk();

    $article = saveArticle()->json('data.id');
    $this->deleteJson("api/v1/admin/article-categories/{$this->category->uuid}")->assertUnprocessable();
    $this->deleteJson("api/v1/admin/articles/{$article}")->assertOk();
    $this->deleteJson("api/v1/admin/article-categories/{$this->category->uuid}")->assertOk();

    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::AUDITOR)->create(), ['*']);
    $this->getJson('api/v1/admin/article-categories')->assertOk();
    $this->postJson('api/v1/admin/article-categories', ['name' => 'A', 'slug' => 'a'])->assertForbidden();
});

it('seeds the categories only when there are none', function () {
    $this->seed(ArticleCategoriesSeeder::class);
    expect(ArticleCategory::query()->count())->toBe(1);

    $this->category->delete();
    $this->seed(ArticleCategoriesSeeder::class);
    expect(ArticleCategory::query()->orderBy('position')->pluck('slug')->all())->toBe(['research-reports', 'newsletters', 'fact-sheets', 'investment-advice', 'financial-literacy']);
});
