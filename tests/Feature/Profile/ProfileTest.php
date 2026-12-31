<?php

use App\Enums\AuditEventEnum;
use App\Enums\TransactionStatusEnum;
use App\Enums\TransactionTypeEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\ClientAccount;
use App\Models\Customer;
use App\Models\Media;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Storage::fake('cloudinary');
    config(['auth.mfa.admin.always_on' => false, 'auth.mfa.customer.always_on' => false]);
});

it('lets a customer change their details, and audits only real changes', function () {
    $customer = Customer::factory()->create(['country' => 'NG', 'first_name' => 'Ada']);
    Sanctum::actingAs($customer, ['*']);
    $this->getJson('api/v1/client/profile')->assertOk()->assertJsonPath('data.email', $customer->email)->assertJsonPath('data.country', 'NG');

    $this->patchJson('api/v1/client/profile', ['country' => 'gh', 'first_name' => 'Eve', 'email' => 'new@example.com', 'status' => 'suspended'])
        ->assertOk()->assertJsonPath('data.country', 'GH')->assertJsonPath('data.email', $customer->email)->assertJsonPath('data.status', 'active')->assertJsonPath('data.first_name', 'Ada');
    expect($customer->fresh()->phone_verified_at)->not->toBeNull();
    $this->patchJson('api/v1/client/profile', ['country' => 'GH'])->assertOk();
    expect(AuditLog::query()->sole()->event)->toBe(AuditEventEnum::PROFILE_UPDATED);

    $this->patchJson('api/v1/client/profile', ['phone' => '+2348012345678'])->assertOk()->assertJsonPath('data.phone_verified_at', null);
});

it('sets, replaces and removes the photo of either kind of user', function (string $audience, string $model) {
    $account = $model::factory()->create();
    Sanctum::actingAs($account, ['*']);

    foreach (['first.png', 'second.png'] as $name) {
        $photo = $this->postJson("api/v1/{$audience}/media", ['file' => UploadedFile::fake()->image($name), 'is_public' => true])->assertCreated()->json('data');
        $this->patchJson("api/v1/{$audience}/profile", ['avatar_id' => $photo['id']])->assertOk()->assertJsonPath('data.avatar_url', $photo['url']);
    }

    $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'password'])->assertOk()->assertJsonPath('data.user.avatar_url', $photo['url']);
    $this->patchJson("api/v1/{$audience}/profile", ['phone' => '+2348012345678'])->assertJsonPath('data.phone', '+2348012345678')->assertJsonPath('data.avatar_url', $photo['url']);
    $this->patchJson("api/v1/{$audience}/profile", ['avatar_id' => null])->assertOk()->assertJsonPath('data.avatar_url', null);
})->with(['customer' => ['client', Customer::class], 'admin' => ['admin', Admin::class]]);

it('rejects invalid details', function (array $data, string $field) {
    Customer::factory()->create(['phone' => '+2348000000001']);
    Sanctum::actingAs(Customer::factory()->create(), ['*']);

    $this->patchJson('api/v1/client/profile', $data)->assertJsonValidationErrors($field);
})->with([
    'country name' => [['country' => 'Nigeria'], 'country'],
    'phone of someone else' => [['phone' => '+2348000000001'], 'phone'],
]);

it('accepts only your own public image as the photo', function (Closure $media) {
    $customer = Customer::factory()->create();
    Sanctum::actingAs($customer, ['*']);

    $this->patchJson('api/v1/client/profile', ['avatar_id' => $media($customer)->uuid])->assertJsonValidationErrors('avatar_id');
})->with([
    'of someone else' => [fn () => Media::factory()->create()],
    'private' => [fn (Customer $customer) => Media::factory()->for($customer, 'uploader')->create(['is_public' => false])],
    'document' => [fn (Customer $customer) => Media::factory()->document()->for($customer, 'uploader')->create()],
]);

it('closes a customer account, ends its sessions and keeps the records', function () {
    $customer = Customer::factory()->create();
    Transaction::factory()->for($customer)->create(['status' => TransactionStatusEnum::FAILED]);
    Transaction::factory()->for($customer)->state(['amount' => 5000])->completed()->create();
    Transaction::factory()->for($customer)->completed()->create(['type' => TransactionTypeEnum::WITHDRAWAL, 'amount' => 5000]);
    $document = Media::factory()->privateOf($customer)->create();
    $photo = Media::factory()->for($customer, 'uploader')->create();
    $credentials = ['email' => $customer->email, 'password' => 'password'];
    $token = $this->postJson('api/v1/auth/client/signin', $credentials)->assertOk()->json('data.token');

    $this->withToken($token)->deleteJson('api/v1/client/profile', ['current_password' => 'wrong'])->assertJsonValidationErrors('current_password');
    $this->withToken($token)->deleteJson('api/v1/client/profile', ['current_password' => 'password'])->assertOk();

    expect($customer->tokens()->count())->toBe(0)
        ->and(Customer::withTrashed()->sole()->trashed())->toBeTrue()
        ->and(Media::query()->pluck('id')->all())->toBe([$document->id])
        ->and($photo->fresh())->toBeNull()
        ->and(AuditLog::query()->where('event', AuditEventEnum::CUSTOMER_DELETED)->sole()->actor_id)->toBe($customer->id);
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('api/v1/client/profile')->assertUnauthorized();
    $this->postJson('api/v1/auth/client/signin', $credentials)->assertUnauthorized();
});

it('does not close an account with money in it or on its way', function (Closure $transactions) {
    $customer = Customer::factory()->create();
    $transactions($customer);
    Sanctum::actingAs($customer, ['*']);

    $this->deleteJson('api/v1/client/profile', ['current_password' => 'password'])->assertUnprocessable();
    expect($customer->fresh()->trashed())->toBeFalse();
})->with([
    'deposit in progress' => [fn (Customer $customer) => Transaction::factory()->for($customer)->create()],
    'partly withdrawn' => [function (Customer $customer) {
        Transaction::factory()->for($customer)->state(['amount' => 5000])->completed()->create();
        Transaction::factory()->for($customer)->completed()->create(['type' => TransactionTypeEnum::WITHDRAWAL, 'amount' => 4999]);
    }],
    'paid in by a joint holder' => [function (Customer $customer) {
        $account = ClientAccount::factory()->create();
        $account->members()->attach($customer);
        Transaction::factory()->completed()->create(['client_account_id' => $account->id]);
    }],
]);

it('lets staff change their name, but not delete their own account', function () {
    Sanctum::actingAs(Admin::factory()->create(), ['*']);

    $this->patchJson('api/v1/admin/profile', ['first_name' => 'Ada'])->assertOk()->assertJsonPath('data.first_name', 'Ada');
    $this->deleteJson('api/v1/admin/profile', ['current_password' => 'password'])->assertStatus(405);
});
