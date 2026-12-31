<?php

use App\Enums\AuditEventEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\Page;
use App\Models\SectionType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('cloudinary');
    $this->seed(RolesAndPermissionsSeeder::class);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create(), ['*']);
});

it('uploads an image, then changes and deletes it, and audits each step', function () {
    $id = $this->postJson('api/v1/admin/media', ['file' => UploadedFile::fake()->image('Team photo.jpg', 640, 480), 'is_public' => 'true', 'context' => 'team_page', 'alt_text' => 'Our team'])
        ->assertCreated()
        ->assertJsonPath('data.kind', 'image')->assertJsonPath('data.is_public', true)->assertJsonPath('data.context', 'team_page')->assertJsonPath('data.title', 'Team photo')->assertJsonPath('data.alt_text', 'Our team')
        ->assertJsonPath('data.width', 640)->assertJsonPath('data.height', 480)
        ->json('data.id');
    $path = Media::query()->sole()->retrieval_id;
    Storage::disk('cloudinary')->assertExists($path);

    $this->patchJson("api/v1/admin/media/{$id}", ['alt_text' => null])->assertOk()->assertJsonPath('data.alt_text', null)->assertJsonPath('data.title', 'Team photo');
    $this->deleteJson("api/v1/admin/media/{$id}")->assertOk();

    Storage::disk('cloudinary')->assertMissing($path);
    expect(Media::query()->count())->toBe(0)
        ->and(AuditLog::query()->orderBy('id')->pluck('event')->all())->toBe([AuditEventEnum::MEDIA_UPLOADED, AuditEventEnum::MEDIA_UPDATED, AuditEventEnum::MEDIA_DELETED]);
});

it('rejects files that are not accepted', function (Closure $file) {
    $this->postJson('api/v1/admin/media', ['file' => $file()])->assertJsonValidationErrors('file');
    expect(Media::query()->count())->toBe(0);
})->with([
    'svg' => [fn () => UploadedFile::fake()->createWithContent('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')],
    // A real upload: fake() reports the type its name suggests.
    'web page named as an image' => [function () {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'upload'), '<!DOCTYPE html><html><script>1</script></html>');

        return new UploadedFile($path, 'a.jpg', 'image/jpeg', test: true);
    }],
    'image over the image limit but under the video limit' => [fn () => UploadedFile::fake()->image('a.jpg')->size(11000)],
    'no file' => [fn () => null],
]);

it('keeps a file that current content uses, and names the content', function () {
    SectionType::factory()->create(['key' => 'banner', 'fields' => [['key' => 'image', 'type' => 'media', 'label' => 'Image', 'is_required' => false, 'kinds' => ['image'], 'is_multiple' => false]]]);
    [$inSection, $inSeo] = Media::factory()->count(2)->create();
    $pageId = $this->postJson('api/v1/admin/pages', [
        'slug' => 'home', 'title' => 'Home page', 'seo' => ['image_id' => $inSeo->uuid],
        'sections' => [['type' => 'banner', 'data' => ['image' => $inSection->uuid]]],
    ])->assertCreated()->json('data.id');

    foreach ([$inSection, $inSeo] as $media) {
        $this->deleteJson("api/v1/admin/media/{$media->uuid}")->assertUnprocessable()->assertJsonPath('message', 'This file is in use by: Home page.');
    }

    $this->deleteJson("api/v1/admin/pages/{$pageId}")->assertOk();
    $this->deleteJson("api/v1/admin/media/{$inSection->uuid}")->assertOk();
    expect(Page::query()->count())->toBe(0);
});

it('filters the library', function () {
    Media::factory()->create(['title' => 'Office']);
    Media::factory()->document()->create(['title' => 'Fact sheet']);

    $this->getJson('api/v1/admin/media?kind=document')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Fact sheet');
    $this->getJson('api/v1/admin/media?search=office')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Office');
});

it('needs no content permission to upload and manage your own files', function () {
    $library = Media::factory()->create();
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::OPERATIONS)->create(), ['*']);

    $id = $this->postJson('api/v1/admin/media', ['file' => UploadedFile::fake()->image('receipt.jpg'), 'context' => 'reconciliation'])
        ->assertCreated()->assertJsonPath('data.is_public', false)->assertJsonPath('data.url', null)->json('data.id');
    $this->getJson('api/v1/admin/media')->assertJsonPath('meta.total', 2);
    $this->getJson('api/v1/admin/media?context=reconciliation&is_public=false')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
    $this->postJson("api/v1/admin/media/{$id}/download-link")->assertOk();
    $this->patchJson("api/v1/admin/media/{$id}", ['context' => 'Not valid'])->assertJsonValidationErrors('context');
    $this->deleteJson("api/v1/admin/media/{$id}")->assertOk();

    // Someone else's library file: look, but not change.
    $this->getJson("api/v1/admin/media/{$library->uuid}")->assertOk();
    $this->patchJson("api/v1/admin/media/{$library->uuid}", ['title' => 'Mine'])->assertForbidden();
    $this->deleteJson("api/v1/admin/media/{$library->uuid}")->assertForbidden();
});
