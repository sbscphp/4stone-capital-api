<?php

use App\Enums\ProductStatusEnum;
use App\Models\Article;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Models\SiteBlock;
use App\Services\Content\PublicContentCache;
use Illuminate\Support\Facades\DB;

function queriesOf(string $uri): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    test()->getJson("api/v1/{$uri}")->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

it('answers a repeated request without the database', function (string $uri) {
    Page::factory()->published('Home')->create(['slug' => 'home']);
    Product::factory()->published('Fund')->create(['slug' => 'fund']);
    Article::factory()->published('News')->create(['slug' => 'news']);
    SiteBlock::factory()->published('Header')->create(['slug' => 'header']);

    $first = $this->getJson("api/v1/{$uri}")->assertOk();
    expect(queriesOf($uri))->toBe(0);
    $second = $this->getJson("api/v1/{$uri}")->assertOk();

    expect($second->json('data'))->toBe($first->json('data'))->and($second->json('meta.request_id'))->not->toBe($first->json('meta.request_id'))
        ->and(collect($second->json('meta'))->except(['request_id', 'timestamp'])->all())->toBe(collect($first->json('meta'))->except(['request_id', 'timestamp'])->all());
})->with(['pages', 'pages/home', 'products?per_page=5', 'products/fund', 'articles?page=1', 'articles/news', 'article-categories', 'site-blocks']);

it('keeps empty objects as objects', function () {
    Page::factory()->published('Home')->create(['slug' => 'home']);
    $read = fn (): string => json_encode(json_decode($this->getJson('api/v1/pages/home')->getContent())->data);
    $first = $read();

    expect($read())->toBe($first);
    $blocks = fn (): string => json_encode(json_decode($this->getJson('api/v1/site-blocks')->getContent())->data);
    expect([$blocks(), $blocks()])->toBe(['{}', '{}']);
});

it('shows a change at once, also through content that links to it', function () {
    $product = Product::factory()->published('Fund')->create(['slug' => 'fund', 'status' => ProductStatusEnum::DRAFT]);
    $this->getJson('api/v1/products/fund')->assertJsonPath('data.is_waitlist_open', true);
    $this->getJson('api/v1/pages')->assertOk();

    $product->update(['status' => ProductStatusEnum::OPEN]);
    $this->getJson('api/v1/products/fund')->assertJsonPath('data.is_waitlist_open', false);

    $product->delete();
    $this->getJson('api/v1/products/fund')->assertNotFound();
});

it('drops the cache after the commit, and only for what visitors see', function () {
    $flushes = 0;
    $this->mock(PublicContentCache::class)->shouldReceive('flush')->andReturnUsing(function () use (&$flushes): void {
        $flushes++;
    });

    $page = Page::factory()->create();
    $media = Media::factory()->create();
    $flushes = 0;

    DB::transaction(function () use ($page, &$flushes): void {
        $page->touch();
        expect($flushes)->toBe(0);
    });
    expect($flushes)->toBe(1);

    $media->fresh()->update(['alt_text' => 'New']);
    expect($flushes)->toBe(2);

    Media::factory()->create();
    Media::factory()->create(['is_public' => false])->fresh()->update(['title' => 'x']);
    $page->versions()->create(['number' => 9, 'title' => 'Draft', 'sections' => [], 'contributor_ids' => [], 'status' => 'draft']);
    expect($flushes)->toBe(2);
});

it('does not keep free text, errors or empty lists', function (string $uri) {
    Page::factory()->published('Home')->create(['slug' => 'home']);
    $this->getJson("api/v1/{$uri}");
    DB::enableQueryLog();
    DB::flushQueryLog();
    $this->getJson("api/v1/{$uri}");

    expect(DB::getQueryLog())->not->toBeEmpty();
})->with(['pages?search=home', 'pages/missing', 'articles?page=2', 'pages?page[]=1']);

it('can be turned off', function () {
    config(['content.cache_minutes' => 0]);
    Page::factory()->published('Home')->create(['slug' => 'home']);
    queriesOf('pages/home');

    expect(queriesOf('pages/home'))->toBeGreaterThan(0);
});

it('never serves a reply built before a change', function () {
    $cache = app(PublicContentCache::class);
    $cache->remember('x', function () use ($cache): string {
        $cache->flush();

        return 'old';
    });

    expect($cache->remember('x', fn (): string => 'new'))->toBe('new')->and($cache->remember('x', fn (): string => 'newer'))->toBe('new');
});
