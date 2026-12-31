<?php

use App\Enums\RoleEnum;
use App\Models\Admin;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

const PROJECTION = 'api/v1/tools/investment-projection';
const AMORTIZATION = 'api/v1/tools/amortization';

// Expected values were worked out apart from the code, with exact fractions and the closed formulas.
it('projects growth', function (array $input, int $futureValue, int $contributed) {
    $data = $this->postJson(PROJECTION, $input)->assertOk()->json('data');

    expect($data['future_value'])->toBe($futureValue)
        ->and($data['total_contributed'])->toBe($contributed)
        ->and($data['total_interest'])->toBe($futureValue - $contributed)
        ->and($data['schedule'])->toHaveCount($input['years'])
        ->and(end($data['schedule']))->toBe(['year' => $input['years'], 'contributed' => $contributed, 'interest' => $futureValue - $contributed, 'value' => $futureValue]);
})->with([
    'compounded yearly' => [['principal' => 100_000_000, 'annual_rate' => 12, 'years' => 2, 'compounding' => 'annually'], 125_440_000, 100_000_000],
    'compounded every six months' => [['principal' => 100_000_000, 'annual_rate' => 12.5, 'years' => 10, 'compounding' => 'semi_annually'], 336_185_342, 100_000_000],
    'monthly by default' => [['principal' => 50_000_000, 'annual_rate' => '15', 'years' => 5, 'contribution' => 1_000_000], 193_933_575, 110_000_000],
    'quarterly contributions only' => [['principal' => 0, 'annual_rate' => 10, 'years' => 5, 'compounding' => 'quarterly', 'contribution' => 3_000_000, 'contribution_frequency' => 'quarterly'], 76_633_973, 60_000_000],
    'contributions between compounding dates' => [['principal' => 0, 'annual_rate' => 12, 'years' => 2, 'compounding' => 'annually', 'contribution' => 1_000_000], 26_839_200, 24_000_000],
    'no interest' => [['principal' => 500, 'annual_rate' => 0, 'years' => 1, 'contribution' => 10], 620, 620],
]);

it('spreads a loan over equal payments that add up to the kobo', function (array $input, int $payment) {
    $data = $this->postJson(AMORTIZATION, $input)->assertOk()->assertJsonPath('data.monthly_payment', $payment)->json('data');
    $schedule = collect($data['schedule']);

    expect($schedule)->toHaveCount($input['term_months'])
        ->and($schedule->last()['balance'])->toBe(0)
        ->and($schedule->sum('principal'))->toBe($input['principal'])
        ->and($schedule->sum('interest'))->toBe($data['total_interest'])
        ->and($schedule->sum('payment'))->toBe($data['total_paid'])
        ->and($schedule->min('interest'))->toBeGreaterThanOrEqual(0)
        ->and($schedule->every(fn (array $row): bool => abs($row['payment'] - $payment) <= 1))->toBeTrue();
})->with([
    'one year' => [['principal' => 10_000_000, 'annual_rate' => 12, 'term_months' => 12], 888_488],
    'twenty years' => [['principal' => 1_000_000_000, 'annual_rate' => 18.75, 'term_months' => 240], 16_012_661],
    'no interest' => [['principal' => 1000, 'annual_rate' => 0, 'term_months' => 3], 333],
    'every limit at once' => [['principal' => 1_000_000_000_000, 'annual_rate' => 100, 'term_months' => 480], 83_333_333_333],
]);

it('refuses a result too large for a browser', function () {
    $this->postJson(PROJECTION, ['principal' => 1_000_000_000_000, 'annual_rate' => 100, 'years' => 40])->assertUnprocessable()->assertJsonMissingPath('data.future_value');
});

it('rejects invalid input', function (string $uri, array $input, string $field) {
    $this->postJson($uri, ['principal' => 100, 'annual_rate' => 10, 'years' => 1, 'term_months' => 12, ...$input])->assertJsonValidationErrors($field);
})->with([
    'part of a kobo' => [PROJECTION, ['principal' => 10.5], 'principal'],
    'negative rate' => [PROJECTION, ['annual_rate' => -1], 'annual_rate'],
    'rate as an exponent' => [PROJECTION, ['annual_rate' => '1e1'], 'annual_rate'],
    'too many years' => [PROJECTION, ['years' => 41], 'years'],
    'unknown frequency' => [PROJECTION, ['compounding' => 'daily'], 'compounding'],
    'negative contribution' => [PROJECTION, ['contribution' => -1], 'contribution'],
    'nothing borrowed' => [AMORTIZATION, ['principal' => 0], 'principal'],
    'rate with too many decimals' => [AMORTIZATION, ['annual_rate' => '1.23456'], 'annual_rate'],
    'too long' => [AMORTIZATION, ['term_months' => 481], 'term_months'],
]);

it('shows the disclaimer staff wrote with every result', function () {
    $this->getJson('api/v1/tools')->assertOk()->assertJsonPath('data.disclaimer', config('calculators.disclaimer'))->assertJsonPath('data.frequencies.0.value', 'monthly');

    $this->seed(RolesAndPermissionsSeeder::class);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);
    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['calculator_disclaimer' => '']])->assertJsonValidationErrors('settings.calculator_disclaimer');
    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['calculator_disclaimer' => 'Only an estimate.']])->assertOk();

    $this->getJson('api/v1/tools')->assertJsonPath('data.disclaimer', 'Only an estimate.');
    $this->postJson(PROJECTION, ['principal' => 100, 'annual_rate' => 10, 'years' => 1])->assertJsonPath('data.disclaimer', 'Only an estimate.')->assertJsonPath('data.currency', 'NGN');
    $this->postJson(AMORTIZATION, ['principal' => 100, 'annual_rate' => 10, 'term_months' => 1])->assertJsonPath('data.disclaimer', 'Only an estimate.');
});
