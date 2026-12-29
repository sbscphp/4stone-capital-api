<?php

use App\Enums\AuditEventEnum;
use App\Enums\MediaPurposeEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Media;
use App\Models\SectionType;
use App\Services\External\Media\CloudinaryService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('cloudinary');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->customer = Customer::factory()->create();
});

it('lets a customer send an onboarding document that has no public address', function () {
    Sanctum::actingAs($this->customer, ['*']);

    $id = $this->postJson('api/v1/client/media', ['file' => UploadedFile::fake()->create('Ada Obi passport.pdf', 100, 'application/pdf'), 'purpose' => 'content'])
        ->assertCreated()->assertJsonPath('data.purpose', 'onboarding_document')->assertJsonPath('data.title', 'Ada Obi passport')->assertJsonPath('data.url', null)
        ->json('data.id');
    $media = Media::query()->sole();
    expect($media->isUploadedBy($this->customer))->toBeTrue()->and($media->retrieval_id)->toStartWith('kyc/')->not->toContain('ada');

    $this->travelTo(now()->startOfSecond());
    $link = $this->postJson("api/v1/client/media/{$id}/download-link")->assertOk();
    expect($link->json('data.url'))->not->toBeEmpty()->and(now()->diffInMinutes($link->json('data.expires_at')))->toEqual(5);

    $this->getJson('api/v1/client/media')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
    $this->deleteJson("api/v1/client/media/{$id}")->assertOk();
    Storage::disk('cloudinary')->assertMissing($media->retrieval_id);

    $entries = AuditLog::query()->orderBy('id')->get();
    expect($entries->pluck('event')->all())->toBe([AuditEventEnum::MEDIA_UPLOADED, AuditEventEnum::MEDIA_ACCESSED, AuditEventEnum::MEDIA_DELETED])
        ->and(json_encode($entries))->not->toContain('Ada Obi passport');
});

it('hides a document from other customers', function () {
    $media = Media::factory()->onboarding($this->customer)->create();
    Sanctum::actingAs(Customer::factory()->create(), ['*']);

    $this->getJson('api/v1/client/media')->assertJsonPath('meta.total', 0);
    $this->getJson("api/v1/client/media/{$media->uuid}")->assertNotFound();
    $this->postJson("api/v1/client/media/{$media->uuid}/download-link")->assertNotFound();
    $this->patchJson("api/v1/client/media/{$media->uuid}", ['title' => 'Mine'])->assertNotFound();
    $this->deleteJson("api/v1/client/media/{$media->uuid}")->assertNotFound();
});

it('opens a document to staff who review KYC, and to no other staff', function () {
    $media = Media::factory()->onboarding($this->customer)->create();

    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(), ['*']);
    $this->getJson('api/v1/admin/media')->assertJsonPath('meta.total', 0);
    $this->getJson("api/v1/admin/media/{$media->uuid}")->assertNotFound();
    $this->deleteJson("api/v1/admin/media/{$media->uuid}")->assertNotFound();
    $this->postJson("api/v1/admin/media/{$media->uuid}/download-link")->assertNotFound();

    $officer = Admin::factory()->withRole(RoleEnum::COMPLIANCE_OFFICER)->create();
    Sanctum::actingAs($officer, ['*']);
    $this->postJson("api/v1/admin/media/{$media->uuid}/download-link")->assertOk();
    $entry = AuditLog::query()->sole();
    expect($entry->event)->toBe(AuditEventEnum::MEDIA_ACCESSED)->and($entry->actor->is($officer))->toBeTrue();
});

it('does not let even a super admin change or delete what a customer sent', function () {
    $media = Media::factory()->onboarding($this->customer)->create();
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);

    $this->patchJson("api/v1/admin/media/{$media->uuid}", ['title' => 'Changed'])->assertForbidden();
    $this->deleteJson("api/v1/admin/media/{$media->uuid}")->assertForbidden();
    expect($media->fresh())->not->toBeNull();
});

it('never lets a personal file onto the website', function () {
    SectionType::factory()->create(['key' => 'files', 'fields' => [['key' => 'file', 'type' => 'media', 'label' => 'File', 'is_required' => false, 'kinds' => ['image', 'document'], 'is_multiple' => false]]]);
    $document = Media::factory()->onboarding($this->customer)->create();
    $avatar = Media::factory()->for($this->customer, 'uploader')->create(['purpose' => MediaPurposeEnum::AVATAR]);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);

    $this->postJson('api/v1/admin/pages', ['slug' => 'a', 'title' => 'A', 'sections' => [['type' => 'files', 'data' => ['file' => $document->uuid]]]])->assertJsonValidationErrors('sections.0.data.file');
    $this->postJson('api/v1/admin/pages', ['slug' => 'a', 'title' => 'A', 'cover_image_id' => $avatar->uuid, 'seo' => ['image_id' => $avatar->uuid]])->assertJsonValidationErrors(['cover_image_id', 'seo.image_id']);
});

it('sets, replaces and removes the photo of either kind of user', function (string $audience, string $model) {
    $account = $model::factory()->create();
    Sanctum::actingAs($account, ['*']);
    $upload = fn () => $this->postJson("api/v1/{$audience}/avatar", ['file' => UploadedFile::fake()->image('me.png')])->assertCreated()->assertJsonPath('data.purpose', 'avatar');

    $upload();
    $first = Media::query()->sole();
    $upload();
    $second = Media::query()->sole();
    expect($second->is($first))->toBeFalse()->and($account->fresh()->avatar->is($second))->toBeTrue();
    Storage::disk('cloudinary')->assertMissing($first->retrieval_id);

    config(['auth.mfa.admin.always_on' => false, 'auth.mfa.customer.always_on' => false]);
    $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'password'])->assertOk()->assertJsonPath('data.user.avatar_url', $second->url);

    $this->deleteJson("api/v1/{$audience}/avatar")->assertOk();
    expect(Media::query()->count())->toBe(0)->and($account->fresh()->avatar_id)->toBeNull();
})->with(['customer' => ['client', Customer::class], 'admin' => ['admin', Admin::class]]);

it('accepts only what each purpose allows', function (string $uri, Closure $file) {
    Sanctum::actingAs($this->customer, ['*']);

    $this->postJson("api/v1/client/{$uri}", ['file' => $file()])->assertJsonValidationErrors('file');
})->with([
    'document as a photo' => ['avatar', fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')],
    'photo over its limit' => ['avatar', fn () => UploadedFile::fake()->image('a.jpg')->size(2100)],
    'video as an onboarding document' => ['media', fn () => UploadedFile::fake()->create('a.mp4', 10, 'video/mp4')],
]);

it('signs private Cloudinary links for the right file, type and time', function (string $id, string $mimeType, string $path, array $expected) {
    config(['filesystems.disks.cloudinary' => ['driver' => 'cloudinary', 'cloud_name' => 'demo', 'api_key' => 'key', 'api_secret' => 'secret', 'folder' => '4stone', 'url' => ['secure' => true]]]);
    Storage::forgetDisk('cloudinary');
    $expiresAt = now()->addMinutes(5);

    $url = app(CloudinaryService::class)->temporaryUrl($id, $mimeType, $expiresAt);
    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    expect(parse_url($url, PHP_URL_PATH))->toEndWith($path)
        ->and($query)->toMatchArray([...$expected, 'type' => 'authenticated', 'expires_at' => (string) $expiresAt->getTimestamp()])->toHaveKey('signature')
        ->and($url)->not->toContain('secret');
})->with([
    'image' => ['kyc/private-a', 'image/jpeg', '/demo/image/download', ['public_id' => '4stone/kyc/private-a', 'format' => 'jpg']],
    'pdf' => ['kyc/private-b.pdf', 'application/pdf', '/demo/raw/download', ['public_id' => '4stone/kyc/private-b.pdf']],
]);
