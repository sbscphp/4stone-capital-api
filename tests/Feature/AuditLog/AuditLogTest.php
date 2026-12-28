<?php

use App\Enums\AuditEventEnum;
use App\Enums\RoleEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\ClientAccount;
use App\Models\Customer;
use App\Models\Transaction;
use App\Services\AuditLog\AuditLogService;
use App\Services\Transaction\TransactionService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

function audit(Admin|Customer|null $actor, AuditEventEnum $event = AuditEventEnum::LOGIN_SUCCEEDED, ?ClientAccount $account = null): string
{
    $subject = $account === null ? $actor : Transaction::factory()->create(['client_account_id' => $account->id]);

    return app(AuditLogService::class)->record($event, $subject, ['old' => 1], ['new' => 2], actor: $actor)->uuid;
}

/** @return array<int, string> */
function visibleLogs(Customer|Admin $viewer, string $query = ''): array
{
    Sanctum::actingAs($viewer, ['*']);
    $audience = $viewer instanceof Admin ? 'admin' : 'client';

    return test()->getJson("api/v1/{$audience}/audit-logs{$query}")->assertOk()->json('data.*.id');
}

it('shows a customer without a joint account only their own actions', function () {
    [$me, $stranger] = Customer::factory()->count(2)->create();
    $staff = Admin::factory()->create();
    // The same numeric id as $me in another table must not match.
    $staff->forceFill(['id' => $me->id])->save();
    $account = ClientAccount::factory()->withMembers($me)->create();

    $signIn = audit($me);
    $deposit = audit($me, AuditEventEnum::PAYMENT_INITIALIZED, $account);
    audit($stranger);
    audit($staff);
    audit(null, AuditEventEnum::PAYMENT_COMPLETED, $account);

    expect(visibleLogs($me))->toBe([$deposit, $signIn])
        ->and(visibleLogs($me, "?client_account_id={$account->uuid}"))->toBe([$deposit, $signIn]);
});

it('shows joint holders each other\'s sign-ins and actions on the joint account, but not their other accounts', function () {
    [$me, $partner, $stranger, $otherPartner] = Customer::factory()->count(4)->create();
    $joint = ClientAccount::factory()->joint()->withMembers($me, $partner)->create();
    $otherJoint = ClientAccount::factory()->joint()->withMembers($me, $otherPartner)->create();
    $mine = ClientAccount::factory()->withMembers($me)->create();
    $partners = ClientAccount::factory()->withMembers($partner)->create();
    $partnersOtherJoint = ClientAccount::factory()->joint()->withMembers($partner, $stranger)->create();

    $mySignIn = audit($me);
    $myDeposit = audit($me, AuditEventEnum::PAYMENT_INITIALIZED, $mine);
    $partnerJoint = audit($partner, AuditEventEnum::PAYMENT_INITIALIZED, $joint);
    $partnerPassword = audit($partner, AuditEventEnum::PASSWORD_CHANGED);
    $otherPartnerSignIn = audit($otherPartner);
    audit($partner, AuditEventEnum::PAYMENT_INITIALIZED); // not linked to any account
    audit($partner, AuditEventEnum::PAYMENT_INITIALIZED, $partners);
    audit($partner, AuditEventEnum::PAYMENT_INITIALIZED, $partnersOtherJoint);
    audit($stranger);

    expect(visibleLogs($me))->toBe([$otherPartnerSignIn, $partnerPassword, $partnerJoint, $myDeposit, $mySignIn])
        ->and(visibleLogs($me, "?client_account_id={$joint->uuid}"))->toBe([$partnerPassword, $partnerJoint, $mySignIn])
        ->and(visibleLogs($me, "?client_account_id={$otherJoint->uuid}"))->toBe([$otherPartnerSignIn, $mySignIn])
        ->and(visibleLogs($me, "?client_account_id={$mine->uuid}"))->toBe([$myDeposit, $mySignIn])
        ->and(visibleLogs($me, "?actor_id={$partner->uuid}"))->toBe([$partnerPassword, $partnerJoint]);

    Sanctum::actingAs($partner, ['*']);
    $this->getJson("api/v1/client/audit-logs?client_account_id={$mine->uuid}")->assertNotFound();
});

it('shows institutional signatories each other\'s actions on the account, but not their sign-ins', function () {
    [$me, $colleague] = Customer::factory()->count(2)->create();
    $company = ClientAccount::factory()->institutional()->withMembers($me, $colleague)->create();
    $deposit = audit($colleague, AuditEventEnum::PAYMENT_INITIALIZED, $company);
    audit($colleague);

    expect(visibleLogs($me))->toBe([$deposit])
        ->and(visibleLogs($me, "?client_account_id={$company->uuid}"))->toBe([$deposit]);
});

it('hides recorded values, and a co-holder\'s email and IP address, from customers', function () {
    [$me, $partner] = Customer::factory()->count(2)->create();
    $joint = ClientAccount::factory()->joint()->withMembers($me, $partner)->create();
    audit($partner, AuditEventEnum::PAYMENT_INITIALIZED, $joint);
    Sanctum::actingAs($me, ['*']);

    $entry = $this->getJson('api/v1/client/audit-logs')->assertOk()->json('data.0');

    expect($entry['actor'])->toBe(['type' => 'customer', 'id' => $partner->uuid, 'name' => $partner->full_name])
        ->and($entry['is_own'])->toBeFalse()
        ->and($entry['client_account'])->toBe(['id' => $joint->uuid, 'type' => 'joint'])
        ->and(array_intersect(array_keys($entry), ['ip_address', 'old_values', 'new_values', 'metadata', 'user_agent', 'subject']))->toBe([])
        ->and(visibleLogs($me, '?search='.urlencode($partner->email)))->toBe([]);
});

it('shows staff the actions of customers, staff and the system, with filters', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $auditor = Admin::factory()->withRole(RoleEnum::AUDITOR)->create(['first_name' => 'Uche', 'last_name' => 'Eze', 'email' => 'uche@4stone.test']);
    $customer = Customer::factory()->create(['first_name' => 'Ada', 'last_name' => 'Obi', 'email' => 'ada@4stone.test']);
    $account = ClientAccount::factory()->withMembers($customer)->create();

    $this->travelTo('2026-12-01 10:00:00');
    $byCustomer = audit($customer);
    $this->travelTo('2026-12-02 23:30:00');
    $byStaff = audit($auditor);
    $this->travelTo('2026-12-03 10:00:00');
    $bySystem = audit(null, AuditEventEnum::PAYMENT_COMPLETED, $account);
    $customer->delete();

    expect(visibleLogs($auditor))->toBe([$bySystem, $byStaff, $byCustomer])
        ->and(visibleLogs($auditor, '?sort=created_at'))->toBe([$byCustomer, $byStaff, $bySystem])
        ->and(visibleLogs($auditor, '?actor_type=customer'))->toBe([$byCustomer])
        ->and(visibleLogs($auditor, '?actor_type=admin'))->toBe([$byStaff])
        ->and(visibleLogs($auditor, '?actor_type=system'))->toBe([$bySystem])
        ->and(visibleLogs($auditor, '?search=ada%20obi'))->toBe([$byCustomer])
        ->and(visibleLogs($auditor, '?event=payment.completed'))->toBe([$bySystem])
        ->and(visibleLogs($auditor, "?client_account_id={$account->uuid}"))->toBe([$bySystem])
        ->and(visibleLogs($auditor, '?from=2026-12-02&to=2026-12-02'))->toBe([$byStaff]);

    $this->getJson("api/v1/admin/audit-logs/{$byCustomer}")->assertOk()
        ->assertJsonPath('data.actor.name', 'Ada Obi')
        ->assertJsonPath('data.new_values', ['new' => 2])
        ->assertJsonPath('data.subject.type', 'customer');
    $this->getJson('api/v1/admin/audit-logs?from=2026-12-05&to=2026-12-01')->assertJsonValidationErrors('to');
});

it('links a deposit to the client account it funds, for members only', function () {
    config(['services.payment.default' => 'alajepay', 'services.payment.gateways.alajepay' => ['url' => 'https://alaje.test/api/v1', 'secret_key' => 'sk', 'webhook_secret' => 'wh']]);
    Http::preventStrayRequests();
    Http::fake(['alaje.test/*' => Http::response(['status' => true, 'success' => true, 'data' => ['reference' => 'gw_1', 'checkout_url' => 'https://pay.test/1', 'authorization_url' => 'https://pay.test/1']])]);
    [$me, $partner, $stranger] = Customer::factory()->count(3)->create();
    $joint = ClientAccount::factory()->joint()->withMembers($me, $partner)->create();

    Sanctum::actingAs($partner, ['*']);
    app(TransactionService::class)->initializeDeposit($partner, ['amount' => 500_000], $joint);

    expect(visibleLogs($me))->toHaveCount(1)
        ->and(fn () => app(TransactionService::class)->initializeDeposit($stranger, ['amount' => 500_000], $joint))->toThrow(ApiException::class);
});
