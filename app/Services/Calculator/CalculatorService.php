<?php

namespace App\Services\Calculator;

use App\Enums\FrequencyEnum;
use App\Exceptions\ApiException;

/**
 * The website's calculators. Nothing is stored. Money goes in and comes out as whole kobo; in
 * between it is kept to SCALE decimals, so rounding never adds up.
 */
class CalculatorService
{
    private const SCALE = 40;

    /**
     * The largest whole number a browser reads exactly.
     */
    private const MAX_RESULT = '9007199254740991';

    /**
     * Growth of an investment, year by year. Contributions are paid at the end of their period.
     * Interest accrues monthly and starts earning interest itself at each compounding date.
     *
     * @param  array{principal: int|string, annual_rate: int|float|string, years: int|string, compounding?: string, contribution?: int|string, contribution_frequency?: string}  $data
     * @return array{future_value: int, total_contributed: int, total_interest: int, schedule: array<int, array{year: int, contributed: int, interest: int, value: int}>}
     */
    public function projectInvestment(array $data): array
    {
        $rate = $this->monthlyRate($data['annual_rate']);
        $contribution = (int) ($data['contribution'] ?? 0);
        $contributionMonths = FrequencyEnum::from($data['contribution_frequency'] ?? FrequencyEnum::MONTHLY->value)->months();
        $compoundingMonths = FrequencyEnum::from($data['compounding'] ?? FrequencyEnum::MONTHLY->value)->months();

        $contributed = (int) $data['principal'];
        $balance = (string) $contributed;
        $accrued = '0';
        $schedule = [];

        for ($month = 1; $month <= (int) $data['years'] * 12; $month++) {
            $accrued = bcadd($accrued, bcmul($balance, $rate, self::SCALE), self::SCALE);

            if ($month % $contributionMonths === 0) {
                $balance = bcadd($balance, (string) $contribution, self::SCALE);
                $contributed += $contribution;
            }

            if ($month % $compoundingMonths === 0) {
                $balance = bcadd($balance, $accrued, self::SCALE);
                $accrued = '0';
            }

            if ($month % 12 === 0) {
                $value = $this->toKobo($balance);
                $schedule[] = ['year' => intdiv($month, 12), 'contributed' => $contributed, 'interest' => $value - $contributed, 'value' => $value];
            }
        }

        $final = $schedule[array_key_last($schedule)];

        return [
            'future_value' => $final['value'],
            'total_contributed' => $final['contributed'],
            'total_interest' => $final['interest'],
            'schedule' => $schedule,
        ];
    }

    /**
     * Repayment of a loan in equal monthly payments. Rounding to whole kobo can make a payment in the
     * schedule differ by one from `monthly_payment`; the schedule always ends at exactly zero.
     *
     * @param  array{principal: int|string, annual_rate: int|float|string, term_months: int|string}  $data
     * @return array{monthly_payment: int, total_paid: int, total_interest: int, schedule: array<int, array{number: int, payment: int, principal: int, interest: int, balance: int}>}
     */
    public function amortize(array $data): array
    {
        $rate = $this->monthlyRate($data['annual_rate']);
        $months = (int) $data['term_months'];
        $balance = (string) (int) $data['principal'];
        $payment = $this->monthlyPayment($balance, $rate, $months);

        $roundedBalance = (int) $balance;
        $totalInterest = 0;
        $schedule = [];

        for ($number = 1; $number <= $months; $number++) {
            $interest = bcmul($balance, $rate, self::SCALE);
            $balance = bcsub(bcadd($balance, $interest, self::SCALE), $payment, self::SCALE);

            $roundedInterest = $this->toKobo($interest);
            $newBalance = $number === $months ? 0 : $this->toKobo($balance);
            $principal = $roundedBalance - $newBalance;
            $schedule[] = ['number' => $number, 'payment' => $principal + $roundedInterest, 'principal' => $principal, 'interest' => $roundedInterest, 'balance' => $newBalance];

            $roundedBalance = $newBalance;
            $totalInterest += $roundedInterest;
        }

        return [
            'monthly_payment' => $this->toKobo($payment),
            'total_paid' => (int) $data['principal'] + $totalInterest,
            'total_interest' => $totalInterest,
            'schedule' => $schedule,
        ];
    }

    /**
     * principal × rate × growth ÷ (growth − 1), where growth is (1 + rate) ^ months.
     */
    private function monthlyPayment(string $principal, string $rate, int $months): string
    {
        if (bccomp($rate, '0', self::SCALE) === 0) {
            return bcdiv($principal, (string) $months, self::SCALE);
        }

        $growth = bcpow(bcadd('1', $rate, self::SCALE), (string) $months, self::SCALE);

        return bcdiv(bcmul(bcmul($principal, $rate, self::SCALE), $growth, self::SCALE), bcsub($growth, '1', self::SCALE), self::SCALE);
    }

    private function monthlyRate(int|float|string $annualPercent): string
    {
        return bcdiv((string) $annualPercent, '1200', self::SCALE);
    }

    private function toKobo(string $amount): int
    {
        $rounded = bcadd($amount, '0.5', 0);

        if (bccomp($rounded, self::MAX_RESULT) > 0) {
            throw new ApiException('The result is too large to show. Lower the amount, the rate or the time.', 422);
        }

        return (int) $rounded;
    }
}
