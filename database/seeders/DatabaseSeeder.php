<?php

namespace Database\Seeders;

use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class, SiteBlocksSeeder::class, ArticleCategoriesSeeder::class]);

        // Demo accounts and products for local development only — never seeded in staging or production.
        if (! app()->isLocal()) {
            return;
        }

        Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'admin@4stone.test',
        ]);

        Customer::factory()->create([
            'first_name' => 'Test',
            'last_name' => 'Customer',
            'email' => 'customer@4stone.test',
        ]);

        $this->call(TestProductsSeeder::class);
    }
}
