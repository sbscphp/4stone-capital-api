<?php

use App\Enums\AccountStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Notifications\Content\ContentChangesRequestedNotification;
use App\Notifications\Content\ContentSubmittedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->author = Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(['first_name' => 'Ada', 'last_name' => 'Obi']);
    $this->reviewer = Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create();
});

function submitPage(): string
{
    Sanctum::actingAs(test()->author, ['*']);
    $version = test()->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => 'Home page'])->assertCreated()->json('data.working_version.id');
    test()->postJson("api/v1/admin/content-versions/{$version}/submit")->assertOk();

    return $version;
}

it('tells everyone who may approve, by email and in the app', function () {
    Notification::fake();
    $superAdmin = Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();
    $others = [
        Admin::factory()->withRole(RoleEnum::AUDITOR)->create(),
        Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(['status' => AccountStatusEnum::INACTIVE]),
    ];
    submitPage();

    Notification::assertSentTo([$this->reviewer, $superAdmin], ContentSubmittedNotification::class, fn ($notification, array $channels): bool => $channels === ['mail', 'database']);
    Notification::assertNotSentTo([$this->author, ...$others], ContentSubmittedNotification::class);
});

it('shows notifications in the app and marks them read', function () {
    $version = submitPage();
    Sanctum::actingAs($this->reviewer, ['*']);

    $id = $this->getJson('api/v1/admin/notifications')->assertOk()->assertJsonPath('meta.unread_count', 1)
        ->assertJsonPath('data.0.type', 'content.submitted')
        ->assertJsonPath('data.0.message', 'Ada Obi submitted "Home page" for review.')
        ->assertJsonPath('data.0.data.content_version_id', $version)->assertJsonPath('data.0.data.content_type', 'page')
        ->assertJsonPath('data.0.read_at', null)->json('data.0.id');

    Sanctum::actingAs($this->author, ['*']);
    $this->getJson('api/v1/admin/notifications')->assertJsonPath('meta.total', 0);
    $this->postJson("api/v1/admin/notifications/{$id}/read")->assertNotFound();

    Sanctum::actingAs($this->reviewer, ['*']);
    $this->postJson("api/v1/admin/notifications/{$id}/read")->assertOk();
    $this->getJson('api/v1/admin/notifications?is_read=false')->assertJsonPath('meta.total', 0)->assertJsonPath('meta.unread_count', 0);
    $this->getJson('api/v1/admin/notifications?is_read=true')->assertJsonPath('meta.total', 1);
});

it('tells the author what to change', function () {
    $version = submitPage();
    Sanctum::actingAs($this->reviewer, ['*']);
    $this->postJson("api/v1/admin/content-versions/{$version}/request-changes", ['note' => 'Shorten the intro'])->assertOk();

    Sanctum::actingAs($this->author, ['*']);
    $this->getJson('api/v1/admin/notifications')->assertJsonPath('meta.unread_count', 1)->assertJsonPath('data.0.type', 'content.changes_requested')
        ->assertJsonPath('data.0.message', $this->reviewer->full_name.' asked for changes to "Home page": Shorten the intro');
    $this->postJson('api/v1/admin/notifications/read-all')->assertOk();
    $this->getJson('api/v1/admin/notifications')->assertJsonPath('meta.unread_count', 0);
});

it('links the email to the version in the back office', function () {
    config(['app.frontend_urls.admin' => 'https://admin.test/']);
    $mail = (new ContentChangesRequestedNotification('abc', 'page', 'Home', 'Ada Obi', 'Shorten it'))->toMail($this->author);

    expect($mail->actionUrl)->toBe('https://admin.test/content-versions/abc')->and($mail->introLines[0])->toContain('Shorten it');
});

it('gives customers a list of their own', function () {
    Sanctum::actingAs(Customer::factory()->create(), ['*']);

    $this->getJson('api/v1/client/notifications')->assertOk()->assertJsonPath('meta.unread_count', 0);
});
