<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Company::query()->updateOrCreate(
            ['code' => 'DEFAULT'],
            [
                'name' => 'Default Company',
                'gstin' => '33AAAAA0000A1Z5',
                'address' => "12 Market Road\nCoimbatore 641001",
                'phone' => '9876543210',
                'email' => 'accounts@default.example',
                'is_active' => true,
            ],
        );

        Company::query()->updateOrCreate(
            ['code' => 'NORTH'],
            [
                'name' => 'Northwind Traders',
                'gstin' => '29BBBBB1111B1Z6',
                'address' => "88 Brigade Road\nBengaluru 560001",
                'phone' => '9123456780',
                'email' => 'accounts@northwind.example',
                'is_active' => true,
            ],
        );
    }
}
