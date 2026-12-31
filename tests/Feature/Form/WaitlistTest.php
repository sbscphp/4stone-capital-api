<?php

use App\Enums\ProductStatusEnum;
use App\Enums\RoleEnum;
use App\Enums\SystemSettingEnum;
use App\Models\Admin;
use App\Models\Product;
use App\Models\WaitlistEntry;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class]);
    $this->product = Product::factory()->published('New Fund')->create(['slug' => 'new-fund', 'name' => 'New Fund', 'status' => ProductStatusEnum::DRAFT]);
    $this->form = ['product_id' => $this->product->uuid, 'first_name' => 'Ada', 'last_name' => 'Obi', 'email' => ' Ada@Example.com', 'phone' => '+2348012345678', 'country' => 'NG', 'consent' => true];
});

it('keeps an entry with the wording that was agreed to', function () {
    $consent = $this->getJson('api/v1/forms')->assertOk()->json('data.consent_text');
    $this->postJson('api/v1/waitlist-entries', $this->form)->assertCreated()->assertJsonPath('data', null);

    $entry = WaitlistEntry::query()->sole();
    expect($entry->email)->toBe('ada@example.com')->and($entry->consent_text)->toBe($consent)->and($consent)->not->toBeEmpty()
        ->and($entry->consented_at)->not->toBeNull()->and($entry->product_id)->toBe($this->product->id);
});

it('answers a second sign-up the same way and changes nothing', function () {
    $first = $this->postJson('api/v1/waitlist-entries', $this->form)->assertCreated()->json('message');
    $second = $this->postJson('api/v1/waitlist-entries', [...$this->form, 'first_name' => 'Someone else'])->assertCreated()->json('message');

    expect($second)->toBe($first)->and(WaitlistEntry::query()->sole()->first_name)->toBe('Ada');
});

it('is only for live products that are not open yet', function (ProductStatusEnum $status, bool $isOpen) {
    $this->product->update(['status' => $status]);

    $this->getJson('api/v1/products/new-fund')->assertJsonPath('data.is_waitlist_open', $isOpen);
    $this->postJson('api/v1/waitlist-entries', $this->form)->assertStatus($isOpen ? 201 : 422);
})->with([
    [ProductStatusEnum::DRAFT, true], [ProductStatusEnum::APPROVED, true], [ProductStatusEnum::OPEN, false], [ProductStatusEnum::CLOSED, false],
]);

it('does not reveal products that are not on the website', function () {
    $hidden = Product::factory()->create(['status' => ProductStatusEnum::DRAFT]);

    $this->postJson('api/v1/waitlist-entries', [...$this->form, 'product_id' => $hidden->uuid])->assertJsonValidationErrorFor('product_id');
});

it('needs consent and valid details', function () {
    $this->postJson('api/v1/waitlist-entries', [...$this->form, 'consent' => false, 'email' => 'nope', 'phone' => 'abc', 'country' => 'Nigeria'])
        ->assertStatus(422)->assertJsonValidationErrors(['consent', 'email', 'phone', 'country']);
});

it('drops spam while saying it worked', function () {
    $this->postJson('api/v1/waitlist-entries', [...$this->form, 'website' => 'https://spam.test'])->assertCreated()->assertJsonPath('message', 'You are on the waitlist');

    expect(WaitlistEntry::query()->count())->toBe(0);
});

it('limits how many forms one address sends', function () {
    foreach (range(1, 5) as $number) {
        $this->postJson('api/v1/waitlist-entries', [...$this->form, 'email' => "ada{$number}@example.com"])->assertCreated();
    }

    $this->postJson('api/v1/waitlist-entries', $this->form)->assertTooManyRequests();
});

it('lists, filters and deletes entries for staff', function () {
    $entry = WaitlistEntry::factory()->for($this->product)->create(['last_name' => 'Obi']);
    WaitlistEntry::factory()->create(['last_name' => 'Bello']);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::RELATIONSHIP_MANAGER)->create(), ['*']);

    $this->getJson('api/v1/admin/waitlist-entries')->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson("api/v1/admin/waitlist-entries?product_id={$this->product->uuid}")->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.product.name', 'New Fund');
    $this->getJson('api/v1/admin/waitlist-entries?search=bello')->assertJsonPath('meta.total', 1);
    $this->deleteJson("api/v1/admin/waitlist-entries/{$entry->uuid}")->assertOk();

    expect(WaitlistEntry::query()->count())->toBe(1);
    $this->assertDatabaseHas('audit_logs', ['event' => 'waitlist.entry_deleted']);
});

it('exports a file that is safe to open, and records it', function () {
    WaitlistEntry::factory()->for($this->product)->create(['first_name' => '=HYPERLINK("x")', 'last_name' => 'Obi, "Jr"', 'phone' => '+2348012345678']);
    WaitlistEntry::factory()->create();
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::RELATIONSHIP_MANAGER)->create(), ['*']);

    $response = $this->get("api/v1/admin/waitlist-entries/export?product_id={$this->product->uuid}")->assertOk();
    $lines = explode("\n", trim(substr($response->streamedContent(), 3)));
    $row = str_getcsv($lines[1], escape: '');

    expect($response->headers->get('Content-Type'))->toContain('text/csv')->and($lines)->toHaveCount(2)
        ->and($row[1])->toBe('\'=HYPERLINK("x")')->and($row[2])->toBe('Obi, "Jr"')->and($row[4])->toBe('+2348012345678');
    $this->assertDatabaseHas('audit_logs', ['event' => 'waitlist.exported']);
});

it('lets auditors look but not export or delete, and others nothing', function () {
    $entry = WaitlistEntry::factory()->create();
    $this->getJson('api/v1/admin/waitlist-entries')->assertUnauthorized();

    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::AUDITOR)->create(), ['*']);
    $this->getJson('api/v1/admin/waitlist-entries')->assertOk();
    $this->getJson('api/v1/admin/waitlist-entries/export')->assertForbidden();
    $this->deleteJson("api/v1/admin/waitlist-entries/{$entry->uuid}")->assertForbidden();

    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(), ['*']);
    $this->getJson('api/v1/admin/waitlist-entries')->assertForbidden();
});

it('uses the consent text staff set', function () {
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);
    $this->patchJson('api/v1/admin/system-settings', ['settings' => [SystemSettingEnum::FORM_CONSENT_TEXT->value => 'New wording']])->assertOk();

    $this->getJson('api/v1/forms')->assertJsonPath('data.consent_text', 'New wording');
});
