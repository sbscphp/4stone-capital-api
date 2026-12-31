<?php

use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Notifications\ContactMessage\ContactMessageReceivedNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class]);
    $this->manager = Admin::factory()->withRole(RoleEnum::RELATIONSHIP_MANAGER)->create();
    $this->form = ['name' => 'Ada Obi', 'email' => 'ada@example.com', 'subject' => 'Hello', 'message' => 'Visit https://evil.test', 'consent' => true];
});

it('keeps the message and tells the staff who answer', function () {
    Notification::fake();
    $auditor = Admin::factory()->withRole(RoleEnum::AUDITOR)->create();
    $this->postJson('api/v1/contact-messages', $this->form)->assertCreated()->assertJsonPath('data', null);

    expect(ContactMessage::query()->sole()->message)->toBe('Visit https://evil.test');
    Notification::assertSentTo($this->manager, ContactMessageReceivedNotification::class, function ($notification, array $channels): bool {
        $mail = $notification->toMail($this->manager);

        return $channels === ['mail', 'database'] && ! str_contains(json_encode($mail->toArray()), 'evil') && str_contains($mail->actionUrl, ContactMessage::query()->sole()->uuid);
    });
    Notification::assertNotSentTo($auditor, ContactMessageReceivedNotification::class);
    Notification::assertCount(1);
});

it('drops spam while saying it worked', function () {
    Notification::fake();
    $this->postJson('api/v1/contact-messages', [...$this->form, 'website' => 'x'])->assertCreated();

    expect(ContactMessage::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('needs a message, a way to answer, and consent', function () {
    $this->postJson('api/v1/contact-messages', [])->assertJsonValidationErrors(['name', 'email', 'message', 'consent']);
    $this->postJson('api/v1/contact-messages', [...$this->form, 'message' => str_repeat('a', 5001)])->assertJsonValidationErrorFor('message');
});

it('lets staff mark messages handled and back', function () {
    $message = ContactMessage::factory()->create();
    ContactMessage::factory()->create();
    Sanctum::actingAs($this->manager, ['*']);

    $this->patchJson("api/v1/admin/contact-messages/{$message->uuid}", ['is_handled' => true])->assertOk()
        ->assertJsonPath('data.is_handled', true)->assertJsonPath('data.handled_by', $this->manager->full_name);
    $this->getJson('api/v1/admin/contact-messages?is_handled=true')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $message->uuid);
    $this->getJson('api/v1/admin/contact-messages?is_handled=false')->assertJsonPath('meta.total', 1);
    $this->patchJson("api/v1/admin/contact-messages/{$message->uuid}", ['is_handled' => false])->assertJsonPath('data.handled_at', null)->assertJsonPath('data.handled_by', null);
});

it('shows, exports and deletes messages', function () {
    $message = ContactMessage::factory()->create(['name' => 'Ada', 'message' => "\n=1+1"]);
    Sanctum::actingAs($this->manager, ['*']);

    $this->getJson("api/v1/admin/contact-messages/{$message->uuid}")->assertOk()->assertJsonPath('data.name', 'Ada');
    expect($this->get('api/v1/admin/contact-messages/export')->assertOk()->streamedContent())->toContain("'\n=1+1");
    $this->deleteJson("api/v1/admin/contact-messages/{$message->uuid}")->assertOk();
    $this->assertModelMissing($message);
    $this->assertDatabaseHas('audit_logs', ['event' => 'contact_message.exported']);
    $this->assertDatabaseHas('audit_logs', ['event' => 'contact_message.deleted']);
});

it('lets auditors look only', function () {
    $message = ContactMessage::factory()->create();
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::AUDITOR)->create(), ['*']);

    $this->getJson("api/v1/admin/contact-messages/{$message->uuid}")->assertOk();
    $this->getJson('api/v1/admin/contact-messages/export')->assertForbidden();
    $this->patchJson("api/v1/admin/contact-messages/{$message->uuid}", ['is_handled' => true])->assertForbidden();
});
