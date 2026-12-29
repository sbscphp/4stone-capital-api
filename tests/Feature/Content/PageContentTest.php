<?php

use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Media;
use App\Models\Page;
use App\Models\SectionType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['content.approval_required' => false]);
    $this->seed(RolesAndPermissionsSeeder::class);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(), ['*']);
});

function sectionType(array ...$fields): SectionType
{
    return SectionType::factory()->create(['key' => 'block', 'fields' => array_map(fn (array $field): array => ['label' => ucfirst($field['key']), 'help' => null, 'is_required' => false, ...$field], $fields)]);
}

function savePage(array $data, string $slug = 'home')
{
    return test()->postJson('api/v1/admin/pages', ['slug' => $slug, 'title' => 'Home', 'sections' => [['type' => 'block', 'data' => $data]]]);
}

it('stores ids and shows the website the real files, links and values', function () {
    sectionType(
        ['key' => 'heading', 'type' => 'text'],
        ['key' => 'body', 'type' => 'rich_text'],
        ['key' => 'columns', 'type' => 'number'],
        ['key' => 'is_wide', 'type' => 'boolean'],
        ['key' => 'since', 'type' => 'date'],
        ['key' => 'tone', 'type' => 'select', 'choices' => [['value' => 'calm', 'label' => 'Calm']], 'is_multiple' => false],
        ['key' => 'button', 'type' => 'link'],
        ['key' => 'gallery', 'type' => 'media', 'kinds' => ['image'], 'is_multiple' => true],
        ['key' => 'related', 'type' => 'reference', 'reference_types' => ['page'], 'is_multiple' => true],
        ['key' => 'steps', 'type' => 'repeater', 'fields' => [['key' => 'icon', 'type' => 'media', 'label' => 'Icon', 'is_required' => false, 'kinds' => ['image'], 'is_multiple' => false]]],
        ['key' => 'note', 'type' => 'text'],
        ['key' => 'logos', 'type' => 'media', 'kinds' => ['image'], 'is_multiple' => true],
    );
    [$first, $second] = Media::factory()->count(2)->create();
    $live = Page::factory()->published('About us')->create(['slug' => 'about']);
    $hidden = Page::factory()->create();

    $version = savePage([
        'heading' => 'Welcome', 'body' => '<p onclick="x()">Hi</p><script>1</script>', 'columns' => '3', 'is_wide' => '1', 'since' => '2026-11-01', 'tone' => 'calm',
        'button' => ['label' => 'About', 'reference' => ['type' => 'page', 'id' => $live->uuid]],
        'gallery' => [$second->uuid, $first->uuid],
        'related' => [['type' => 'page', 'id' => $live->uuid], ['type' => 'page', 'id' => $hidden->uuid]],
        'steps' => [['icon' => $first->uuid], []],
    ])->assertCreated()
        ->assertJsonPath('data.working_version.sections.0.data.gallery', [$second->uuid, $first->uuid])
        ->assertJsonCount(2, 'data.working_version.media')
        ->json('data.working_version.id');
    $this->postJson("api/v1/admin/content-versions/{$version}/publish")->assertOk();

    $response = $this->getJson('api/v1/pages/home')->assertOk()->assertJsonPath('data.title', 'Home')->assertJsonPath('data.seo.title', 'Home')->assertJsonPath('data.sections.0.type', 'block');
    $data = $response->json('data.sections.0.data');
    $about = ['type' => 'page', 'id' => $live->uuid, 'slug' => 'about', 'title' => 'About us'];

    expect($data)->toMatchArray([
        'heading' => 'Welcome', 'body' => '<p>Hi</p>', 'columns' => 3, 'is_wide' => true, 'since' => '2026-11-01', 'tone' => 'calm',
        'button' => ['label' => 'About', 'url' => null, 'reference' => $about, 'opens_in_new_tab' => false],
        'related' => [$about],
        'note' => null, 'logos' => [],
    ])
        ->and(array_column($data['gallery'], 'url'))->toBe([$second->url, $first->url])
        ->and($data['steps'][0]['icon']['alt_text'])->toBe($first->alt_text)
        ->and($data['steps'][1])->toBe(['icon' => null]);
});

it('points to the exact field that is wrong', function (array $data, string $error) {
    sectionType(
        ['key' => 'heading', 'type' => 'text', 'max' => 10],
        ['key' => 'columns', 'type' => 'number', 'min' => 1, 'max' => 4],
        ['key' => 'tone', 'type' => 'select', 'choices' => [['value' => 'calm', 'label' => 'Calm']], 'is_multiple' => false],
        ['key' => 'button', 'type' => 'link'],
        ['key' => 'brochure', 'type' => 'media', 'kinds' => ['document'], 'is_multiple' => false],
        ['key' => 'related', 'type' => 'reference', 'reference_types' => ['page'], 'is_multiple' => false],
        ['key' => 'steps', 'type' => 'repeater', 'max_items' => 2, 'fields' => [['key' => 'name', 'type' => 'text', 'label' => 'Name', 'is_required' => false, 'max' => 5]]],
    );
    $image = Media::factory()->create(['uuid' => '01900000-0000-7000-8000-000000000001']);

    savePage($data)->assertJsonValidationErrors("sections.0.data.{$error}");
    expect(Page::query()->count())->toBe(0);
})->with([
    'text too long' => [['heading' => 'More than ten'], 'heading'],
    'text as a list' => [['heading' => ['a']], 'heading'],
    'number out of range' => [['columns' => 5], 'columns'],
    'unknown choice' => [['tone' => 'loud'], 'tone'],
    'link that runs code' => [['button' => ['url' => 'javascript:alert(1)']], 'button.url'],
    'link with two destinations' => [['button' => ['url' => '/a', 'reference' => ['type' => 'page', 'id' => 'x']]], 'button'],
    'file of the wrong kind' => [['brochure' => '01900000-0000-7000-8000-000000000001'], 'brochure'],
    'file that does not exist' => [['brochure' => '01900000-0000-7000-8000-000000000009'], 'brochure'],
    'content that does not exist' => [['related' => ['type' => 'page', 'id' => '01900000-0000-7000-8000-000000000009']], 'related'],
    'reference in the wrong shape' => [['related' => 'home'], 'related'],
    'too many items' => [['steps' => [[], [], []]], 'steps'],
    'wrong value inside an item' => [['steps' => [[], ['name' => 'Too long']]], 'steps.1.name'],
    'item that is not an object' => [['steps' => ['x']], 'steps.0'],
    'field the type does not have' => [['headline' => 'Hi'], 'headline'],
]);

it('rejects an unknown or inactive section type, but keeps an inactive one content already has', function () {
    $type = sectionType(['key' => 'heading', 'type' => 'text']);
    $id = savePage(['heading' => 'Hi'])->json('data.id');
    $type->update(['is_active' => false]);

    savePage(['heading' => 'Hi'], 'other')->assertJsonValidationErrors('sections.0.type');
    $this->postJson('api/v1/admin/pages', ['slug' => 'third', 'title' => 'Third', 'sections' => [['type' => 'nope']]])->assertJsonValidationErrors('sections.0.type');
    $this->patchJson("api/v1/admin/pages/{$id}", ['sections' => [['type' => 'block', 'data' => ['heading' => 'Still here']]]])
        ->assertOk()->assertJsonPath('data.working_version.sections.0.data.heading', 'Still here');
});

it('lets a draft be incomplete, but not what is published', function () {
    sectionType(
        ['key' => 'heading', 'type' => 'text', 'is_required' => true],
        ['key' => 'body', 'type' => 'rich_text', 'is_required' => true],
        ['key' => 'steps', 'type' => 'repeater', 'min_items' => 2, 'fields' => [['key' => 'name', 'type' => 'text', 'label' => 'Name', 'is_required' => true]]],
    );
    $version = savePage(['body' => '<p></p>', 'steps' => [[]]])->assertCreated()->json('data.working_version.id');
    $errors = ['sections.0.data.heading', 'sections.0.data.body', 'sections.0.data.steps', 'sections.0.data.steps.0.name'];

    $this->postJson("api/v1/admin/content-versions/{$version}/submit")->assertJsonValidationErrors($errors);
    $this->postJson("api/v1/admin/content-versions/{$version}/publish")->assertJsonValidationErrors($errors);
    $this->getJson('api/v1/pages/home')->assertNotFound();
});

it('changes only what is sent and keeps section ids', function () {
    sectionType(['key' => 'heading', 'type' => 'text']);
    $id = (string) Str::uuid7();
    $page = $this->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => 'Home', 'seo' => ['description' => 'Old'], 'sections' => [['id' => $id, 'type' => 'block', 'data' => ['heading' => 'Hi']]]])->json('data.id');

    $this->patchJson("api/v1/admin/pages/{$page}", ['title' => 'New'])->assertOk()
        ->assertJsonPath('data.title', 'New')->assertJsonPath('data.working_version.number', 1)
        ->assertJsonPath('data.working_version.seo.description', 'Old')
        ->assertJsonCount(1, 'data.working_version.sections')
        ->assertJsonPath('data.working_version.sections.0.id', $id)->assertJsonPath('data.working_version.sections.0.data.heading', 'Hi');
});

it('checks the address of a page', function (string $slug) {
    Page::factory()->create(['slug' => 'taken']);

    $this->postJson('api/v1/admin/pages', ['slug' => $slug, 'title' => 'Home'])->assertJsonValidationErrors('slug');
})->with(['taken', 'About Us', 'a--b', 'a/b', '~a']);

it('finds pages by status and by title or address', function () {
    Page::factory()->published('About us')->create(['slug' => 'company']);
    $this->postJson('api/v1/admin/pages', ['slug' => 'contact', 'title' => 'Reach us'])->assertCreated();

    $this->getJson('api/v1/admin/pages?status=published')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.slug', 'company')->assertJsonPath('data.0.is_live', true);
    $this->getJson('api/v1/admin/pages?search=reach')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.status', 'draft');
    $this->getJson('api/v1/admin/pages?search=company')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'About us');
});
