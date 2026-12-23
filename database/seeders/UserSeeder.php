<?php

namespace Database\Seeders;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $defaultCompany = Company::query()->where('code', 'DEFAULT')->firstOrFail();
        $northwind = Company::query()->where('code', 'NORTH')->firstOrFail();

        $admin = User::query()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);
        $admin->companies()->attach($defaultCompany->id, ['role' => CompanyRole::Admin->value]);
        $admin->companies()->attach($northwind->id, ['role' => CompanyRole::Admin->value]);

        $manager = User::query()->create([
            'name' => 'Company One Manager',
            'email' => 'manager@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);
        $manager->companies()->attach($defaultCompany->id, ['role' => CompanyRole::Manager->value]);

        $cashier = User::query()->create([
            'name' => 'Company Two Cashier',
            'email' => 'cashier@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);
        $cashier->companies()->attach($northwind->id, ['role' => CompanyRole::Cashier->value]);

        User::query()->create([
            'name' => 'Unassigned User',
            'email' => 'unassigned@example.com',
            'password' => 'password',
            'is_active' => true,
        ]);
    }
}
