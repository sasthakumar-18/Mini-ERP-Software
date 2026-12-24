<?php

namespace Database\Seeders;

use App\Jobs\SendOrderConfirmation;
use App\Models\Company;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Queue;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $this->call([
            CompanySeeder::class,
            UserSeeder::class,
        ]);

        $admin = User::query()->where('email', 'test@example.com')->firstOrFail();
        $currentCompany = app(CurrentCompany::class);

        Company::query()->orderBy('id')->each(function (Company $company) use ($admin, $currentCompany): void {
            $currentCompany->set($company, $admin);

            $this->call([
                ProductSeeder::class,
                CustomerSeeder::class,
                VendorSeeder::class,
                InvoiceSeeder::class,
                ReceiptSeeder::class,
            ]);
        });

        $currentCompany->clear();

        $this->command?->newLine();
        $this->command?->info('Demo logins (password for every account: password)');
        $this->command?->table(
            ['Role', 'Email', 'Password', 'Companies'],
            [
                ['Admin', 'test@example.com', 'password', 'Default Company, Northwind Traders'],
                ['Manager', 'manager@example.com', 'password', 'Default Company'],
                ['Cashier', 'cashier@example.com', 'password', 'Northwind Traders'],
                ['Unassigned', 'unassigned@example.com', 'password', 'None'],
            ],
        );
    }
}
