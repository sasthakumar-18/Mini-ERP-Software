<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Services\CurrentCompany;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $companyCode = app(CurrentCompany::class)->get()?->code ?? 'DEFAULT';

        $customers = $companyCode === 'NORTH'
            ? [
                ['name' => 'Kiran Shah', 'email' => 'kiran.shah@example.com', 'phone' => '9000000001', 'address' => '14 MG Road, Bengaluru'],
                ['name' => 'Meera Iyer', 'email' => 'meera.iyer@example.com', 'phone' => '9000000002', 'address' => '22 Residency Road, Bengaluru'],
                ['name' => 'Walk-in Customer', 'email' => 'walkin.north@example.com', 'phone' => '9000000003', 'address' => 'Counter sale'],
            ]
            : [
                ['name' => 'Asha Rao', 'email' => 'asha@example.com', 'phone' => '9876500001', 'address' => '12 Market Road, Coimbatore'],
                ['name' => 'Rahul Menon', 'email' => 'rahul.menon@example.com', 'phone' => '9876500002', 'address' => '45 Avinashi Road, Coimbatore'],
                ['name' => 'Walk-in Customer', 'email' => 'walkin.default@example.com', 'phone' => '9876500003', 'address' => 'Counter sale'],
            ];

        foreach ($customers as $customer) {
            Customer::query()->create($customer);
        }
    }
}
