<?php

namespace Database\Factories;

use App\Enums\PaymentGatewayEnum;
use App\Enums\TransactionStatusEnum;
use App\Enums\TransactionTypeEnum;
use App\Models\Customer;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => 'DEP_'.Str::ulid(),
            'customer_id' => Customer::factory(),
            'type' => TransactionTypeEnum::DEPOSIT,
            'status' => TransactionStatusEnum::PENDING,
            'amount' => fake()->numberBetween(100_000, 50_000_000),
            'currency' => 'NGN',
            'gateway' => PaymentGatewayEnum::ALAJEPAY,
        ];
    }

    public function gateway(PaymentGatewayEnum $gateway): static
    {
        return $this->state(fn (): array => ['gateway' => $gateway]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => TransactionStatusEnum::COMPLETED,
            'amount_paid' => $attributes['amount'],
            'paid_at' => now(),
            'completed_at' => now(),
        ]);
    }
}
