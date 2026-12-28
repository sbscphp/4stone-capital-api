<?php

namespace Database\Factories;

use App\Enums\ClientAccountTypeEnum;
use App\Models\ClientAccount;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientAccount>
 */
class ClientAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['type' => ClientAccountTypeEnum::INDIVIDUAL];
    }

    public function joint(): static
    {
        return $this->state(fn (): array => ['type' => ClientAccountTypeEnum::JOINT]);
    }

    public function institutional(): static
    {
        return $this->state(fn (): array => ['type' => ClientAccountTypeEnum::INSTITUTIONAL]);
    }

    public function withMembers(Customer ...$customers): static
    {
        return $this->afterCreating(fn (ClientAccount $account) => $account->members()->attach(array_map(fn (Customer $customer): int => $customer->getKey(), $customers)));
    }
}
