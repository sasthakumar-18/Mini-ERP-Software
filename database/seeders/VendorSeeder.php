<?php

namespace Database\Seeders;

use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Database\Seeder;

class VendorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $companyCode = app(CurrentCompany::class)->get()?->code ?? 'DEFAULT';

        $vendors = $companyCode === 'NORTH'
            ? [
                ['name' => 'Deccan Wholesale', 'email' => 'deccan@example.com', 'phone' => '9111100001', 'gstin' => '29CCCCC2222C1Z7', 'address' => 'Peenya Industrial Area, Bengaluru'],
                ['name' => 'South City Distributors', 'email' => 'southcity@example.com', 'phone' => '9111100002', 'gstin' => '29DDDDD3333D1Z8', 'address' => 'Yeshwanthpur, Bengaluru'],
            ]
            : [
                ['name' => 'Nilgiri Supplies', 'email' => 'nilgiri@example.com', 'phone' => '9222200001', 'gstin' => '33EEEEE4444E1Z9', 'address' => 'Mettupalayam Road, Coimbatore'],
                ['name' => 'Kovai Traders', 'email' => 'kovai@example.com', 'phone' => '9222200002', 'gstin' => '33FFFFF5555F1Z1', 'address' => 'Gandhipuram, Coimbatore'],
            ];

        foreach ($vendors as $vendor) {
            Vendor::query()->create($vendor);
        }
    }
}
