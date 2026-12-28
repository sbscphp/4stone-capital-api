<?php

use App\Enums\AccountStatusEnum;
use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Role;
use App\Notifications\Admin\AdminInvitationNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['app.frontend_urls.admin' => 'https://office.4stone.test/', 'auth.mfa.admin.always_on' => false]);
    Notification::fake();
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $this->superAdmin = Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();
});

function staffPayload(array $overrides = []): array
{
    return ['first_name' => 'Ada', 'last_name' => 'Obi', 'email' => 'ada@4stone.test', 'phone' => '+2348012345678', 'role' => RoleEnum::OPERATIONS->value, ...$overrides];
}

/** Token in the link of the last invitation emailed to the admin. */
function invitationToken(Admin $admin): string
{
    $url = Notification::sent($admin, AdminInvitationNotification::class)->last()->toMail($admin)->actionUrl;
    expect($url)->toStartWith('https://office.4stone.test/accept-invitation?token=')->not->toContain($admin->email);
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    return $query['token'];
}

function acceptInvitation(string $token)
{
    return test()->postJson('api/v1/auth/admin/invitation/accept', ['token' => $token, 'password' => 'New-Secret-123', 'password_confirmation' => 'New-Secret-123']);
}

/** A manager of staff and roles who is not a super admin and holds no other permission. */
function staffManager(): Admin
{
    $role = Role::create(['name' => 'staff_manager', 'label' => 'Staff manager', 'guard_name' => 'admin']);
    $role->syncPermissions([PermissionEnum::ADMINS_VIEW->value, PermissionEnum::ADMINS_CREATE->value, PermissionEnum::ADMINS_UPDATE->value, PermissionEnum::ROLES_MANAGE->value]);

    return Admin::factory()->create()->assignRole($role);
}

it('invites a staff member, who sets a password once and can then sign in', function () {
    Sanctum::actingAs($this->superAdmin, ['*']);
    $this->postJson('api/v1/admin/users', staffPayload(['email' => ' ADA@4stone.test ']))
        ->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.roles', ['operations'])
        ->assertJsonPath('data.invitation.is_expired', false);

    $admin = Admin::query()->where('email', 'ada@4stone.test')->sole();
    Notification::assertSentTo($admin, AdminInvitationNotification::class, fn ($notification) => $notification instanceof ShouldBeEncrypted);
    $token = invitationToken($admin);
    expect($admin->invitation_token)->not->toBe($token)->and($admin->invited_by)->toBe($this->superAdmin->id);

    acceptInvitation($token)->assertOk();
    acceptInvitation($token)->assertUnprocessable();

    $this->postJson('api/v1/auth/admin/signin', ['email' => 'ada@4stone.test', 'password' => 'New-Secret-123'])->assertOk();
    expect($admin->fresh()->status)->toBe(AccountStatusEnum::ACTIVE);

    $entries = AuditLog::query()->whereIn('event', [AuditEventEnum::ADMIN_INVITED, AuditEventEnum::ADMIN_INVITATION_ACCEPTED])->orderBy('id')->get();
    expect($entries->map(fn (AuditLog $entry) => $entry->actor->id)->all())->toBe([$this->superAdmin->id, $admin->id]);
});

it('rejects invalid staff details', function (array $input, string $field) {
    Admin::factory()->create(['email' => 'taken@4stone.test']);
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->postJson('api/v1/admin/users', staffPayload($input))->assertJsonValidationErrors($field);
    Notification::assertNothingSent();
})->with([
    'no first name' => [['first_name' => ''], 'first_name'],
    'no phone' => [['phone' => null], 'phone'],
    'bad phone' => [['phone' => 'call me'], 'phone'],
    'used email' => [['email' => 'Taken@4stone.test'], 'email'],
    'unknown role' => [['role' => 'king'], 'role'],
]);

it('resends an invitation, expired or not, after a cooldown, replacing the old link', function () {
    $admin = Admin::factory()->pending('old-token')->withRole(RoleEnum::OPERATIONS)->create();
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->postJson("api/v1/admin/users/{$admin->uuid}/resend-invitation")->assertTooManyRequests();
    Notification::assertNothingSent();

    $this->travel(61)->seconds();
    $this->postJson("api/v1/admin/users/{$admin->uuid}/resend-invitation")->assertOk();
    $this->postJson("api/v1/admin/users/{$admin->uuid}/resend-invitation")->assertTooManyRequests();
    Notification::assertSentToTimes($admin, AdminInvitationNotification::class, 1);
    acceptInvitation('old-token')->assertUnprocessable();
    $expiredToken = invitationToken($admin->fresh());

    $this->travel(73)->hours();
    acceptInvitation($expiredToken)->assertUnprocessable();
    $this->getJson("api/v1/admin/users/{$admin->uuid}")->assertJsonPath('data.invitation.is_expired', true);

    $this->postJson("api/v1/admin/users/{$admin->uuid}/resend-invitation")->assertOk()->assertJsonPath('data.invitation.is_expired', false);
    acceptInvitation(invitationToken($admin->fresh()))->assertOk();

    $this->postJson("api/v1/admin/users/{$admin->uuid}/resend-invitation")->assertUnprocessable();
});

it('lets a pending staff member be edited but not activated or deactivated', function () {
    $admin = Admin::factory()->pending()->withRole(RoleEnum::OPERATIONS)->create();
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->postJson("api/v1/admin/users/{$admin->uuid}/toggle-status")->assertUnprocessable();
    expect($admin->fresh()->status)->toBe(AccountStatusEnum::PENDING);

    $this->patchJson("api/v1/admin/users/{$admin->uuid}", ['first_name' => 'Bola', 'role' => 'auditor'])
        ->assertOk()->assertJsonPath('data.first_name', 'Bola')->assertJsonPath('data.roles', ['auditor']);
    Notification::assertNothingSent();

    $entry = AuditLog::query()->where('event', AuditEventEnum::ADMIN_UPDATED)->sole();
    expect($entry->old_values['role'])->toBe('operations')->and($entry->new_values)->toEqual(['first_name' => 'Bola', 'role' => 'auditor']);
});

it('moves the invitation to the new address when the email of a pending staff member changes', function () {
    $admin = Admin::factory()->pending('old-token')->withRole(RoleEnum::OPERATIONS)->create();
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->patchJson("api/v1/admin/users/{$admin->uuid}", ['email' => 'right@4stone.test'])->assertOk();

    acceptInvitation('old-token')->assertUnprocessable();
    acceptInvitation(invitationToken($admin->fresh()))->assertOk();
});

it('deactivates an active staff member, ending their sessions, and reactivates them', function () {
    $admin = Admin::factory()->withRole(RoleEnum::OPERATIONS)->create();
    $admin->createToken('session');
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->postJson("api/v1/admin/users/{$admin->uuid}/toggle-status")->assertOk()->assertJsonPath('message', 'Staff member deactivated')->assertJsonPath('data.status', 'inactive');
    expect($admin->tokens()->count())->toBe(0);
    $this->postJson('api/v1/auth/admin/signin', ['email' => $admin->email, 'password' => 'password'])->assertForbidden();

    $this->postJson("api/v1/admin/users/{$admin->uuid}/toggle-status")->assertOk()->assertJsonPath('message', 'Staff member activated')->assertJsonPath('data.status', 'active');
    $this->postJson('api/v1/auth/admin/signin', ['email' => $admin->email, 'password' => 'password'])->assertOk();

    expect(AuditLog::query()->whereIn('event', [AuditEventEnum::ADMIN_DEACTIVATED, AuditEventEnum::ADMIN_ACTIVATED])->count())->toBe(2);
});

it('stops staff from deactivating themselves or changing their own role', function () {
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->postJson("api/v1/admin/users/{$this->superAdmin->uuid}/toggle-status")->assertForbidden();
    $this->patchJson("api/v1/admin/users/{$this->superAdmin->uuid}", ['role' => 'auditor'])->assertForbidden();
    expect($this->superAdmin->fresh()->hasRole('super_admin'))->toBeTrue();
});

it('keeps staff from managing or creating anyone with more access than themselves', function () {
    $operations = Admin::factory()->withRole(RoleEnum::OPERATIONS)->create();
    Sanctum::actingAs(staffManager(), ['*']);

    foreach ([$this->superAdmin, $operations] as $target) {
        $this->patchJson("api/v1/admin/users/{$target->uuid}", ['email' => 'mine@4stone.test'])->assertForbidden();
        $this->postJson("api/v1/admin/users/{$target->uuid}/toggle-status")->assertForbidden();
    }
    $this->postJson('api/v1/admin/users', staffPayload(['role' => 'super_admin']))->assertForbidden();
    $this->postJson('api/v1/admin/users', staffPayload(['role' => 'operations']))->assertForbidden();
    $this->postJson('api/v1/admin/users', staffPayload(['role' => 'staff_manager']))->assertCreated();
});

it('lists staff with search and filters', function () {
    Admin::factory()->withRole(RoleEnum::AUDITOR)->create(['first_name' => 'Ada', 'last_name' => 'Obi']);
    Admin::factory()->pending()->withRole(RoleEnum::OPERATIONS)->create(['first_name' => 'Ada', 'last_name' => 'Bello']);
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->getJson('api/v1/admin/users')->assertOk()->assertJsonPath('meta.total', 3);
    $this->getJson('api/v1/admin/users?search=ada%20obi')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.last_name', 'Obi');
    $this->getJson('api/v1/admin/users?status=pending')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.last_name', 'Bello');
    $this->getJson('api/v1/admin/users?sort=last_name&role=operations')->assertJsonPath('meta.total', 1);
    $this->getJson('api/v1/admin/users?to='.now()->subDay()->toDateString())->assertJsonPath('meta.total', 0);
    $this->getJson('api/v1/admin/users?from=yesterday')->assertJsonValidationErrors('from');
    $this->getJson('api/v1/admin/users?status=nope')->assertJsonValidationErrors('status');
    $this->getJson('api/v1/admin/users?role=auditor')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.last_name', 'Obi');
});

it('returns personal settings when signing in, but not in staff management', function () {
    $this->postJson('api/v1/auth/admin/signin', ['email' => $this->superAdmin->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('data.user.settings.mfa.enabled', false);

    $admin = Admin::factory()->withRole(RoleEnum::OPERATIONS)->create();
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->getJson('api/v1/admin/users')->assertOk()->assertJsonMissingPath('data.0.settings');
    $this->postJson('api/v1/admin/users', staffPayload())->assertCreated()->assertJsonMissingPath('data.settings');
    $this->getJson("api/v1/admin/users/{$admin->uuid}")->assertOk()->assertJsonMissingPath('data.settings');
    $this->patchJson("api/v1/admin/users/{$admin->uuid}", ['first_name' => 'Bola'])->assertOk()->assertJsonMissingPath('data.settings');
    $this->postJson("api/v1/admin/users/{$admin->uuid}/toggle-status")->assertOk()->assertJsonMissingPath('data.settings');
});

it('needs the matching permission for every back-office route', function (string $method, string $uri) {
    $target = Admin::factory()->withRole(RoleEnum::OPERATIONS)->create();
    $uri = 'api/v1/admin/'.str_replace(['{admin}', '{role}'], [$target->uuid, Role::findByName('auditor', 'admin')->uuid], $uri);

    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(), ['*']);
    $this->json($method, $uri)->assertForbidden();

    Sanctum::actingAs(Customer::factory()->create(), ['*']);
    $this->json($method, $uri)->assertForbidden();
})->with([
    ['GET', 'users'], ['POST', 'users'], ['GET', 'users/{admin}'], ['PATCH', 'users/{admin}'],
    ['POST', 'users/{admin}/toggle-status'], ['POST', 'users/{admin}/resend-invitation'],
    ['GET', 'permissions'], ['GET', 'roles'], ['POST', 'roles'], ['GET', 'roles/{role}'], ['PATCH', 'roles/{role}'], ['DELETE', 'roles/{role}'],
    ['GET', 'audit-logs'], ['GET', 'system-settings'], ['PATCH', 'system-settings'],
]);
