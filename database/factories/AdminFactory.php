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

    public function inactive(): static
    {
        return $this->state(fn (): array => ['status' => AccountStatusEnum::INACTIVE]);
    }

    /**
     * Invited but has not set a password. Pass the plain token to accept the invitation with it.
     */
    public function pending(string $token = 'invitation-token'): static
    {
        return $this->state(fn (): array => [
            'status' => AccountStatusEnum::PENDING,
            'invitation_token' => hash('sha256', $token),
            'invitation_sent_at' => now(),
            'invitation_expires_at' => now()->addHours(72),
        ]);
    }

    /**
     * Assign a role after creation. The role must already exist (run RolesAndPermissionsSeeder).
     */
    public function withRole(RoleEnum $role): static
    {
        return $this->afterCreating(fn (Admin $admin) => $admin->assignRole($role->value));
    }
}
