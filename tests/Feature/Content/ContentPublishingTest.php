<?php

use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\ContentVersion;
use App\Models\Media;
use App\Models\Role;
use App\Models\SectionType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Date;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['content.approval_required' => false]);
    $this->seed(RolesAndPermissionsSeeder::class);
    SectionType::factory()->create(['key' => 'hero']);
    $this->author = Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create();
    $this->reviewer = Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create();
    Sanctum::actingAs($this->author, ['*']);
});

/** @return array{0: string, 1: string} page id and draft version id */
function draftPage(string $heading = 'First'): array
{
    $page = test()->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => $heading, 'sections' => [['type' => 'hero', 'data' => ['heading' => $heading]]]])->assertCreated();

    return [$page->json('data.id'), $page->json('data.working_version.id')];
}

function act(string $version, string $action, array $data = [])
{
    return test()->postJson("api/v1/admin/content-versions/{$version}/{$action}", $data);
}

function editPage(string $page, string $heading): string
{
    return test()->patchJson("api/v1/admin/pages/{$page}", ['title' => $heading, 'sections' => [['type' => 'hero', 'data' => ['heading' => $heading]]]])->assertOk()->json('data.working_version.id');
}

it('keeps the live version until an edit is published, and can bring an old one back', function () {
    [$page, $first] = draftPage();
    $this->getJson('api/v1/pages/home')->assertNotFound();
    act($first, 'publish')->assertOk()->assertJsonPath('data.status', 'published');

    $second = editPage($page, 'Second');
    expect($second)->not->toBe($first);
    $this->getJson('api/v1/pages/home')->assertJsonPath('data.title', 'First')->assertJsonPath('data.sections.0.data.heading', 'First');
    $this->getJson("api/v1/admin/pages/{$page}")->assertJsonPath('data.is_live', true)->assertJsonPath('data.status', 'draft');

    act($first, 'restore')->assertUnprocessable();
    act($second, 'publish')->assertOk();
    $this->getJson('api/v1/pages/home')->assertJsonPath('data.title', 'Second');

    $third = act($first, 'restore')->assertCreated()->assertJsonPath('data.number', 3)->assertJsonPath('data.status', 'draft')->json('data.id');
    $this->getJson('api/v1/pages/home')->assertJsonPath('data.title', 'Second');
    act($third, 'publish')->assertOk();
    $this->getJson('api/v1/pages/home')->assertJsonPath('data.title', 'First');

    $versions = $this->getJson("api/v1/admin/pages/{$page}/versions")->assertOk()->assertJsonMissingPath('data.0.sections');
    expect(array_column($versions->json('data'), 'status', 'number'))->toBe([3 => 'published', 2 => 'archived', 1 => 'archived']);
});

it('needs a second person to publish when approval is on', function () {
    config(['content.approval_required' => true]);
    [, $version] = draftPage();
    act($version, 'publish')->assertUnprocessable();
    act($version, 'submit')->assertOk()->assertJsonPath('data.status', 'in_review');
    act($version, 'publish')->assertForbidden();
    $this->getJson('api/v1/pages/home')->assertNotFound();

    Sanctum::actingAs($this->reviewer, ['*']);
    act($version, 'publish')->assertOk()->assertJsonPath('data.reviewed_by', $this->reviewer->full_name);
    $this->getJson('api/v1/pages/home')->assertOk();
});

it('does not let anyone who worked on a version approve it, super admins included', function () {
    config(['content.approval_required' => true]);
    [$page, $version] = draftPage();
    $superAdmin = Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();
    Sanctum::actingAs($superAdmin, ['*']);
    editPage($page, 'Touched');

    Sanctum::actingAs($this->author, ['*']);
    act($version, 'submit')->assertOk();
    Sanctum::actingAs($superAdmin, ['*']);
    act($version, 'publish')->assertForbidden();
});

it('follows the approval setting as soon as staff change it', function () {
    [, $version] = draftPage();
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);
    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['content_approval_required' => true]])->assertOk();
    act($version, 'publish')->assertUnprocessable();

    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['content_approval_required' => false]])->assertOk();
    act($version, 'publish')->assertOk();
});

it('sends a version back with a note, after which it can be edited again', function () {
    [$page, $version] = draftPage();
    act($version, 'submit')->assertOk();
    $this->patchJson("api/v1/admin/pages/{$page}", ['title' => 'Sneaky'])->assertUnprocessable();

    act($version, 'request-changes')->assertJsonValidationErrors('note');
    act($version, 'request-changes', ['note' => 'Fix the heading'])->assertOk()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.review_note', 'Fix the heading');
    expect(editPage($page, 'Fixed'))->toBe($version);
    act($version, 'submit')->assertOk()->assertJsonPath('data.review_note', null);
    act($version, 'withdraw')->assertOk()->assertJsonPath('data.status', 'draft');
});

it('publishes a scheduled version when its time comes, in any timezone', function () {
    $this->travelTo(Date::parse('2027-01-10 08:00:00', 'UTC'));
    [$page, $version] = draftPage();
    act($version, 'publish', ['publish_at' => '2027-01-10T08:30:00+01:00'])->assertJsonValidationErrors('publish_at');
    act($version, 'publish', ['publish_at' => '2027-01-10T10:00:00+01:00'])->assertOk()->assertJsonPath('data.status', 'scheduled');
    expect(ContentVersion::query()->sole()->publish_at->utc()->toDateTimeString())->toBe('2027-01-10 09:00:00');
    $this->deleteJson("api/v1/admin/pages/{$page}")->assertUnprocessable();

    $this->travelTo(Date::parse('2027-01-10 08:59:00', 'UTC'));
    $this->artisan('content:publish-scheduled')->assertSuccessful();
    $this->getJson('api/v1/pages/home')->assertNotFound();

    $this->travelTo(Date::parse('2027-01-10 09:00:00', 'UTC'));
    $this->artisan('content:publish-scheduled')->expectsOutput('Published 1, failed 0')->assertSuccessful();
    $this->artisan('content:publish-scheduled')->expectsOutput('Published 0, failed 0');
    $this->getJson('api/v1/pages/home')->assertOk();
});

it('takes a page offline, and only then lets it move or be deleted', function () {
    [$page, $version] = draftPage();
    act($version, 'publish')->assertOk();
    $this->patchJson("api/v1/admin/pages/{$page}", ['slug' => 'start'])->assertUnprocessable();
    $this->deleteJson("api/v1/admin/pages/{$page}")->assertUnprocessable();

    act($version, 'unpublish')->assertOk()->assertJsonPath('data.status', 'archived');
    $this->getJson('api/v1/pages/home')->assertNotFound();
    $this->patchJson("api/v1/admin/pages/{$page}", ['slug' => 'start'])->assertOk()->assertJsonPath('data.slug', 'start');
    $this->deleteJson("api/v1/admin/pages/{$page}")->assertOk();
    $this->postJson('api/v1/admin/pages', ['slug' => 'start', 'title' => 'Again'])->assertCreated();
});

it('discards a draft but never the only version', function () {
    [$page, $first] = draftPage();
    $this->deleteJson("api/v1/admin/content-versions/{$first}")->assertUnprocessable();
    act($first, 'publish')->assertOk();
    $second = editPage($page, 'Second');

    $this->deleteJson("api/v1/admin/content-versions/{$second}")->assertOk();
    $this->deleteJson("api/v1/admin/content-versions/{$first}")->assertUnprocessable();
    $this->getJson("api/v1/admin/pages/{$page}")->assertJsonPath('data.working_version', null)->assertJsonPath('data.title', 'First');
});

it('shows a draft through a signed link only', function () {
    [, $version] = draftPage();
    $url = act($version, 'preview-link')->assertOk()->json('data.url');
    app('auth')->forgetGuards();

    $this->getJson($url)->assertOk()->assertJsonPath('data.sections.0.data.heading', 'First')->assertHeader('Cache-Control', 'no-store, private');
    $this->getJson("api/v1/previews/{$version}")->assertForbidden();
    $this->travel(25)->hours();
    $this->getJson($url)->assertForbidden();
});

it('loses a deleted file from an old version instead of breaking it', function () {
    SectionType::factory()->create(['key' => 'banner', 'fields' => [['key' => 'image', 'type' => 'media', 'label' => 'Image', 'help' => null, 'is_required' => true, 'kinds' => ['image'], 'is_multiple' => false]]]);
    $media = Media::factory()->create();
    $page = $this->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => 'Home', 'sections' => [['type' => 'banner', 'data' => ['image' => $media->uuid]]]]);
    $version = $page->json('data.working_version.id');
    act($version, 'publish')->assertOk();
    act($version, 'unpublish')->assertOk();
    $this->deleteJson("api/v1/admin/media/{$media->uuid}")->assertOk();

    $this->getJson(act($version, 'preview-link')->json('data.url'))->assertOk()->assertJsonPath('data.sections.0.data.image', null);
    $restored = act($version, 'restore')->assertCreated()->json('data.id');
    act($restored, 'publish')->assertJsonValidationErrors('sections.0.data.image');
});

it('needs content.publish to publish, unpublish or reject', function () {
    [, $version] = draftPage();
    act($version, 'submit')->assertOk();
    Role::findByName('content_editor', 'admin')->revokePermissionTo(PermissionEnum::CONTENT_PUBLISH->value);
    Sanctum::actingAs($this->reviewer->fresh(), ['*']);

    act($version, 'publish')->assertForbidden();
    act($version, 'unpublish')->assertForbidden();
    act($version, 'request-changes', ['note' => 'No'])->assertForbidden();
    act($version, 'withdraw')->assertOk();
});

it('audits every step against the page', function () {
    [$page, $version] = draftPage();
    act($version, 'submit');
    act($version, 'publish');
    act($version, 'unpublish');

    $entries = AuditLog::query()->orderBy('id')->get();
    expect($entries->pluck('event')->all())->toBe([
        AuditEventEnum::PAGE_CREATED, AuditEventEnum::CONTENT_DRAFT_SAVED, AuditEventEnum::CONTENT_SUBMITTED, AuditEventEnum::CONTENT_PUBLISHED, AuditEventEnum::CONTENT_UNPUBLISHED,
    ])
        ->and($entries->every(fn (AuditLog $entry): bool => $entry->auditable->uuid === $page))->toBeTrue()
        ->and($entries[3]->metadata)->toEqual(['version' => 1, 'title' => 'First']);
});
