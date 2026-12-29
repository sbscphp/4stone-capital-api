<?php

use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\SectionType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);
});

function heading(array $changes = []): array
{
    return ['key' => 'heading', 'type' => 'text', 'label' => 'Heading', ...$changes];
}

it('creates a type, fills in defaults and drops settings that do not belong to a field', function () {
    $this->postJson('api/v1/admin/section-types', ['key' => 'faq', 'name' => 'FAQ', 'fields' => [
        heading(['max' => 80, 'choices' => ['x']]),
        ['key' => 'items', 'type' => 'repeater', 'label' => 'Questions', 'is_required' => true, 'max_items' => 10, 'fields' => [
            ['key' => 'question', 'type' => 'text', 'label' => 'Question', 'is_required' => true],
        ]],
    ]])->assertCreated()
        ->assertJsonPath('data.is_active', true)->assertJsonPath('data.is_in_use', false)
        ->assertJsonPath('data.fields.0', ['key' => 'heading', 'type' => 'text', 'label' => 'Heading', 'help' => null, 'is_required' => false, 'is_multiline' => false, 'max' => 80])
        ->assertJsonPath('data.fields.1.fields.0.key', 'question');

    expect(AuditLog::query()->sole()->event)->toBe(AuditEventEnum::SECTION_TYPE_CREATED);
});

it('rejects a bad definition', function (array $input, string $error) {
    $this->postJson('api/v1/admin/section-types', ['key' => 'hero', 'name' => 'Hero', 'fields' => [heading()], ...$input])->assertJsonValidationErrors($error);
})->with([
    'key with a hyphen' => [['key' => 'my-hero'], 'key'],
    'no fields' => [['fields' => []], 'fields'],
    'unknown field type' => [['fields' => [heading(['type' => 'colour'])]], 'fields.0.type'],
    'field key with a dot' => [['fields' => [heading(['key' => 'a.b'])]], 'fields.0.key'],
    'two fields with one key' => [['fields' => [heading(), heading()]], 'fields'],
    'select without choices' => [['fields' => [heading(['type' => 'select'])]], 'fields.0.choices'],
    'max below min' => [['fields' => [heading(['min' => 10, 'max' => 5])]], 'fields.0.max'],
    'max over the limit' => [['fields' => [heading(['max' => 999999])]], 'fields.0.max'],
    'repeater without fields' => [['fields' => [heading(['type' => 'repeater'])]], 'fields.0.fields'],
    'bad field inside a repeater' => [['fields' => [heading(['type' => 'repeater', 'fields' => [heading(['label' => null])]])]], 'fields.0.fields.0.label'],
    'repeaters nested too deeply' => [['fields' => [heading(['type' => 'repeater', 'fields' => [heading(['type' => 'repeater', 'fields' => [heading(['type' => 'repeater', 'fields' => [heading()]])]])]])]], 'fields.0.fields.0.fields.0.type'],
]);

it('lets fields of a type in use be added and reworded, but not removed or changed in type', function () {
    $type = SectionType::factory()->create(['key' => 'hero']);
    $uri = "api/v1/admin/section-types/{$type->uuid}";
    $this->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => 'Home', 'sections' => [['type' => 'hero']]])->assertCreated();

    $this->patchJson($uri, ['fields' => [heading(['key' => 'title'])]])->assertUnprocessable();
    $this->patchJson($uri, ['fields' => [heading(['type' => 'number'])]])->assertUnprocessable();
    $this->deleteJson($uri)->assertUnprocessable();
    $this->patchJson($uri, ['key' => 'banner'])->assertJsonValidationErrors('key');

    $this->patchJson($uri, ['key' => 'hero', 'fields' => [heading(['label' => 'Main heading']), heading(['key' => 'intro'])]])
        ->assertOk()->assertJsonPath('data.is_in_use', true)->assertJsonPath('data.fields.0.label', 'Main heading')->assertJsonCount(2, 'data.fields');
});

it('lets anything change while a type is not in use', function () {
    $type = SectionType::factory()->create();

    $this->patchJson("api/v1/admin/section-types/{$type->uuid}", ['fields' => [heading(['key' => 'other', 'type' => 'number'])]])->assertOk();
    $this->deleteJson("api/v1/admin/section-types/{$type->uuid}")->assertOk();
    expect(SectionType::query()->count())->toBe(0);
});

it('needs the permission, which any role can be given', function () {
    $input = ['key' => 'hero', 'name' => 'Hero', 'fields' => [heading()]];
    $editor = Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create();
    Sanctum::actingAs($editor, ['*']);
    $this->getJson('api/v1/admin/section-types')->assertOk();
    $this->postJson('api/v1/admin/section-types', $input)->assertForbidden();

    Role::findByName('content_editor', 'admin')->givePermissionTo(PermissionEnum::SECTION_TYPES_MANAGE->value);
    Sanctum::actingAs($editor->fresh(), ['*']);
    $this->postJson('api/v1/admin/section-types', $input)->assertCreated();
});
