<?php

namespace Database\Factories;

use App\Enums\AccountStatusEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->e164PhoneNumber(),
            'password' => static::$password ??= Hash::make('password'),
            'status' => AccountStatusEnum::ACTIVE,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => AccountStatusEnum::SUSPENDED]);
    }

    /**
     * Assign a role after creation. The role must already exist (run RolesAndPermissionsSeeder).
     */
    public function withRole(RoleEnum $role): static
    {
        return $this->afterCreating(fn (Admin $admin) => $admin->assignRole($role->value));
    }
}
