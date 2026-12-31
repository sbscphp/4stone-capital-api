<?php

use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Media;
use App\Models\Page;
use App\Models\SectionType;
use App\Models\SiteBlock;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SiteBlocksSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['content.approval_required' => false]);
    $this->seed([RolesAndPermissionsSeeder::class, SiteBlocksSeeder::class]);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);
});

function publishBlock(string $slug, array $sections): void
{
    $block = SiteBlock::query()->where('slug', $slug)->sole();
    $version = test()->patchJson("api/v1/admin/site-blocks/{$block->uuid}", ['sections' => $sections])->assertOk()->json('data.working_version.id');
    test()->postJson("api/v1/admin/content-versions/{$version}/publish")->assertOk();
}

it('gives the website all live menus and settings in one reply', function () {
    $this->getJson('api/v1/site-blocks')->assertOk();
    expect($this->getJson('api/v1/site-blocks')->getContent())->toContain('"data":{}');

    $about = Page::factory()->published('About us')->create(['slug' => 'about']);
    $hidden = Page::factory()->create();
    $logo = Media::factory()->create();
    publishBlock('header', [
        ['type' => 'branding', 'data' => ['logo' => $logo->uuid]],
        ['type' => 'menu', 'data' => ['items' => [
            ['link' => ['label' => 'Company', 'reference' => ['type' => 'page', 'id' => $about->uuid]], 'children' => [['link' => ['label' => 'Blog', 'url' => 'https://blog.test']]]],
            ['link' => ['label' => 'Soon', 'reference' => ['type' => 'page', 'id' => $hidden->uuid]]],
        ]]],
    ]);
    publishBlock('site-settings', [['type' => 'contact_details', 'data' => ['email' => 'hello@4stone.test']]]);

    $response = $this->getJson('api/v1/site-blocks')->assertOk()->assertJsonMissingPath('data.footer')
        ->assertJsonPath('data.header.sections.0.data.logo.url', $logo->url)
        ->assertJsonPath('data.site-settings.sections.0.data.email', 'hello@4stone.test');
    $items = $response->json('data.header.sections.1.data.items');
    expect($items[0]['link']['reference']['slug'])->toBe('about')
        ->and($items[0]['children'][0]['link']['url'])->toBe('https://blog.test')
        ->and($items[1]['link']['reference'])->toBeNull()
        ->and($items[1]['children'])->toBe([]);
});

it('takes the same number of queries however many blocks there are', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('api/v1/site-blocks')->assertOk();

        return count(DB::getQueryLog());
    };
    $contact = [['type' => 'contact_details', 'data' => ['email' => 'a@b.test']]];
    publishBlock('header', $contact);
    $one = $count();
    publishBlock('footer', $contact);
    publishBlock('site-settings', $contact);

    expect($count())->toBe($one);
});

it('seeds definitions the API itself would store, and leaves later changes alone', function () {
    foreach (SectionType::query()->get() as $type) {
        $this->patchJson("api/v1/admin/section-types/{$type->uuid}", ['fields' => $type->fields])->assertOk();
        expect($type->fresh()->fields)->toEqual($type->fields);
    }

    $footer = SiteBlock::query()->where('slug', 'footer')->sole();
    $this->deleteJson("api/v1/admin/site-blocks/{$footer->uuid}")->assertOk();
    $this->seed(SiteBlocksSeeder::class);
    expect(SiteBlock::query()->orderBy('slug')->pluck('slug')->all())->toBe(['header', 'site-settings']);
});

it('creates a block of any name, but not one a section can link to', function () {
    $id = $this->postJson('api/v1/admin/site-blocks', ['slug' => 'cookie-notice', 'title' => 'Cookie notice'])->assertCreated()->json('data.id');
    $this->postJson('api/v1/admin/site-blocks', ['slug' => 'header', 'title' => 'Twice'])->assertJsonValidationErrors('slug');

    $this->postJson('api/v1/admin/section-types', ['key' => 'x', 'name' => 'X', 'fields' => [['key' => 'a', 'type' => 'reference', 'label' => 'A', 'reference_types' => ['site_block']]]])
        ->assertJsonValidationErrors('fields.0.reference_types.0');
    $this->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => 'Home', 'sections' => [['type' => 'menu', 'data' => ['items' => [['link' => ['label' => 'A', 'reference' => ['type' => 'site_block', 'id' => $id]]]]]]]])
        ->assertJsonValidationErrors('sections.0.data.items.0.link.reference');
});

it('needs content permissions', function () {
    $block = SiteBlock::query()->first();
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::AUDITOR)->create(), ['*']);

    $this->getJson("api/v1/admin/site-blocks/{$block->uuid}/versions")->assertOk()->assertJsonPath('meta.total', 1);
    $this->patchJson("api/v1/admin/site-blocks/{$block->uuid}", ['title' => 'No'])->assertForbidden();
});
