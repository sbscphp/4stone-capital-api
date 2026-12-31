<?php

use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Article;
use App\Models\ContentVersion;
use App\Models\Media;
use App\Models\Page;
use App\Models\SectionType;
use App\Models\SiteBlock;
use Database\Seeders\ArticleCategoriesSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SampleContentSeeder;
use Database\Seeders\SiteBlocksSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Database\Seeders\TestProductsSeeder;
use Illuminate\Support\Facades\Notification;

function seedSample(): void
{
    test()->seed([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class, SiteBlocksSeeder::class, ArticleCategoriesSeeder::class, TestProductsSeeder::class]);
    Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();
    test()->seed(SampleContentSeeder::class);
}

it('builds a working website, and nothing twice', function () {
    Notification::fake();
    seedSample();
    $count = fn (): array => [Page::query()->count(), Article::query()->count(), SectionType::query()->count(), Media::query()->count(), ContentVersion::query()->count()];
    $before = $count();

    $home = $this->getJson('api/v1/pages/home')->assertOk()->json('data.sections');
    expect(array_column($home, 'type'))->toBe(['hero', 'cards', 'featured_products', 'waitlist_form', 'calculator', 'latest_articles'])
        ->and($home[0]['data']['buttons'][0]['link']['reference']['slug'])->toBe('about')
        ->and($home[0]['data']['image']['url'])->toContain('cloudinary')
        ->and($home[2]['data']['products'])->toHaveCount(2);

    foreach (['about', 'research', 'contact'] as $slug) {
        $this->getJson("api/v1/pages/{$slug}")->assertOk();
    }

    $this->getJson('api/v1/articles')->assertJsonPath('meta.total', 3);
    $blocks = $this->getJson('api/v1/site-blocks')->assertOk()->json('data');
    expect(array_keys($blocks))->toEqualCanonicalizing(['header', 'footer', 'site-settings']);

    $this->seed(SampleContentSeeder::class);
    expect($count())->toBe($before);
    Notification::assertNothingSent();
});

it('leaves existing content alone and skips what does not fit', function () {
    SectionType::factory()->create(['key' => 'faq', 'fields' => [['key' => 'other', 'type' => 'text', 'label' => 'Other', 'help' => null, 'is_required' => true, 'is_multiline' => false]]]);
    $home = Page::factory()->create(['slug' => 'home']);
    seedSample();

    expect($home->fresh()->isLive())->toBeFalse()->and(Page::query()->where('slug', 'about')->exists())->toBeFalse()
        ->and(Page::query()->where('slug', 'contact')->sole()->isLive())->toBeTrue()
        ->and(SiteBlock::query()->where('slug', 'header')->sole()->isLive())->toBeTrue();
});

it('needs an admin, and never runs in production', function () {
    $this->seed([RolesAndPermissionsSeeder::class, SampleContentSeeder::class]);
    expect(SectionType::query()->count())->toBe(0);

    Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();
    app()->detectEnvironment(fn (): string => 'production');
    app(SampleContentSeeder::class)->run();
    expect(SectionType::query()->count())->toBe(0);
});

it('is part of a local db:seed', function () {
    app()->detectEnvironment(fn (): string => 'local');
    app(DatabaseSeeder::class)->setContainer(app())->__invoke();

    expect(Page::query()->whereNotNull('published_version_id')->count())->toBe(4);
});
