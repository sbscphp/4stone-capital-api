<?php

use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\ProductStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Models\Role;
use App\Models\SectionType;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TestProductsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['content.approval_required' => false]);
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->editor = Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create();
    $this->officer = Admin::factory()->withRole(RoleEnum::COMPLIANCE_OFFICER)->create();
    Sanctum::actingAs($this->editor, ['*']);
});

it('publishes a product to the catalogue, whose page changes only through a new version', function () {
    SectionType::factory()->create(['key' => 'hero']);
    $cover = Media::factory()->create();
    $created = $this->postJson('api/v1/admin/products', [
        'slug' => 'money-fund', 'name' => 'Money Fund', 'type' => 'mutual_fund', 'risk_level' => 'low', 'min_investment' => 500000, 'erp_code' => 'MMF01',
        'summary' => 'Steady income', 'cover_image_id' => $cover->uuid, 'sections' => [['type' => 'hero', 'data' => ['heading' => 'Hello']]],
    ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.working_version.title', 'Money Fund');
    $this->getJson('api/v1/products')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('api/v1/products/money-fund')->assertNotFound();

    $this->postJson("api/v1/admin/content-versions/{$created->json('data.working_version.id')}/publish")->assertOk();
    $this->patchJson("api/v1/admin/products/{$created->json('data.id')}", ['summary' => 'Not yet public'])->assertOk()->assertJsonPath('data.is_live', true);

    $this->getJson('api/v1/products')->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.summary', 'Steady income')->assertJsonPath('data.0.cover_image.url', $cover->url)
        ->assertJsonPath('data.0.min_investment', 500000)->assertJsonPath('data.0.is_open_for_subscription', false)
        ->assertJsonMissingPath('data.0.erp_code')->assertJsonMissingPath('data.0.sections');
    $this->getJson('api/v1/products/money-fund')->assertOk()
        ->assertJsonPath('data.sections.0.data.heading', 'Hello')->assertJsonPath('data.seo.description', 'Steady income')->assertJsonPath('data.cover_image.id', $cover->uuid);
});

it('opens for investment only after SEC approval, and audits each step', function () {
    $product = Product::factory()->create();
    $uri = "api/v1/admin/products/{$product->uuid}";
    Sanctum::actingAs($this->officer, ['*']);

    $this->postJson("{$uri}/open")->assertUnprocessable();
    $this->postJson("{$uri}/approve")->assertJsonValidationErrors(['sec_approval_reference', 'sec_approved_at']);
    $this->postJson("{$uri}/approve", ['sec_approval_reference' => 'SEC/42', 'sec_approved_at' => now()->toDateString()])->assertOk()->assertJsonPath('data.status', 'approved');
    expect($product->fresh()->isOpenForSubscription())->toBeFalse();

    $this->postJson("{$uri}/open")->assertOk()->assertJsonPath('data.status', 'open');
    expect($product->fresh()->isOpenForSubscription())->toBeTrue();
    $this->postJson("{$uri}/close")->assertOk();
    $this->postJson("{$uri}/open")->assertOk();

    expect(AuditLog::query()->orderBy('id')->pluck('event')->all())
        ->toBe([AuditEventEnum::PRODUCT_APPROVED, AuditEventEnum::PRODUCT_OPENED, AuditEventEnum::PRODUCT_CLOSED, AuditEventEnum::PRODUCT_OPENED]);
});

it('does not let a content editor launch a product or change approved terms', function () {
    $product = Product::factory()->status(ProductStatusEnum::APPROVED)->create();
    $uri = "api/v1/admin/products/{$product->uuid}";

    $this->postJson("{$uri}/open")->assertForbidden();
    $this->patchJson($uri, ['min_investment' => 1])->assertForbidden();
    $this->patchJson($uri, ['min_investment' => $product->min_investment, 'name' => 'New name'])->assertOk()->assertJsonPath('data.name', 'New name');
});

it('deletes a product only before approval', function () {
    $draft = Product::factory()->create(['slug' => 'fund', 'erp_code' => 'F1']);
    $approved = Product::factory()->status(ProductStatusEnum::CLOSED)->create();

    $this->deleteJson("api/v1/admin/products/{$approved->uuid}")->assertUnprocessable();
    $this->deleteJson("api/v1/admin/products/{$draft->uuid}")->assertOk();
    $this->postJson('api/v1/admin/products', ['slug' => 'fund', 'name' => 'Again', 'type' => 'mutual_fund', 'erp_code' => 'F1'])->assertCreated();
});

it('rejects invalid terms', function (array $input, string $field) {
    Product::factory()->create(['slug' => 'taken', 'erp_code' => 'TAKEN']);

    $this->postJson('api/v1/admin/products', ['slug' => 'fund', 'name' => 'Fund', 'type' => 'mutual_fund', ...$input])->assertJsonValidationErrors($field);
})->with([
    [['slug' => 'taken'], 'slug'], [['erp_code' => 'TAKEN'], 'erp_code'], [['type' => 'crypto'], 'type'],
    [['min_investment' => 10.5], 'min_investment'], [['min_investment' => 0], 'min_investment'], [['currency' => 'naira'], 'currency'],
]);

it('lists in the chosen order and filters', function () {
    Product::factory()->published()->create(['name' => 'Second', 'position' => 2]);
    Product::factory()->published()->status(ProductStatusEnum::OPEN)->create(['name' => 'First', 'position' => 1]);
    Product::factory()->create(['name' => 'Hidden']);

    expect($this->getJson('api/v1/products')->json('data.*.name'))->toBe(['First', 'Second']);
    $this->getJson('api/v1/products?status=open')->assertJsonPath('meta.total', 1);
    $this->getJson('api/v1/admin/products?content_status=published')->assertJsonPath('meta.total', 2);
});

it('keeps permissions for products and pages apart, though versions share routes', function () {
    $page = Page::factory()->published()->create();
    $product = Product::factory()->published()->create();
    $role = Role::create(['name' => 'product_lead', 'label' => 'Product lead', 'guard_name' => 'admin']);
    $role->syncPermissions([PermissionEnum::PRODUCTS_VIEW->value, PermissionEnum::PRODUCTS_MANAGE->value, PermissionEnum::CONTENT_PUBLISH->value]);
    Sanctum::actingAs(Admin::factory()->create()->assignRole($role), ['*']);

    foreach (['restore', 'unpublish'] as $action) {
        $this->postJson("api/v1/admin/content-versions/{$page->publishedVersion->uuid}/{$action}")->assertForbidden();
    }

    $this->getJson("api/v1/admin/content-versions/{$page->publishedVersion->uuid}")->assertForbidden();
    $this->getJson("api/v1/admin/content-versions/{$product->publishedVersion->uuid}")->assertOk();
    $this->postJson("api/v1/admin/content-versions/{$product->publishedVersion->uuid}/restore")->assertCreated();
});

it('can be linked to from a page', function () {
    SectionType::factory()->create(['key' => 'list', 'fields' => [['key' => 'products', 'type' => 'reference', 'label' => 'Products', 'is_required' => false, 'reference_types' => ['product'], 'is_multiple' => true]]]);
    $product = Product::factory()->published('Money Fund')->create(['slug' => 'money-fund']);
    $version = $this->postJson('api/v1/admin/pages', ['slug' => 'home', 'title' => 'Home', 'sections' => [['type' => 'list', 'data' => ['products' => [['type' => 'product', 'id' => $product->uuid]]]]]])->json('data.working_version.id');
    $this->postJson("api/v1/admin/content-versions/{$version}/publish")->assertOk();

    $this->getJson('api/v1/pages/home')->assertJsonPath('data.sections.0.data.products', [['type' => 'product', 'id' => $product->uuid, 'slug' => 'money-fund', 'title' => 'Money Fund', 'summary' => null, 'cover_image' => null]]);
});

it('seeds test products once, and never in production', function () {
    app()->detectEnvironment(fn (): string => 'production');
    app(TestProductsSeeder::class)->run(); // db:seed itself asks for confirmation in production
    expect(Product::query()->count())->toBe(0);

    app()->detectEnvironment(fn (): string => 'testing');
    $this->seed(TestProductsSeeder::class);
    $this->seed(TestProductsSeeder::class);
    $this->getJson('api/v1/products')->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.is_open_for_subscription', true)->assertJsonPath('data.1.is_open_for_subscription', false)
        ->assertJsonPath('data.0.summary', 'A made-up fund that is open for investment.');
});
