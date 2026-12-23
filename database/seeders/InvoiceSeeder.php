<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use App\Services\InvoiceCalculator;
use App\Services\OrderService;
use App\Services\PurchaseInvoiceService;
use Illuminate\Database\Seeder;

class InvoiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $companyCode = app(CurrentCompany::class)->get()?->code ?? 'DEFAULT';
        $purchases = app(PurchaseInvoiceService::class);
        $orders = app(OrderService::class);
        $calculator = app(InvoiceCalculator::class);

        $vendor = Vendor::query()->orderBy('id')->firstOrFail();
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $secondCustomer = Customer::query()->orderBy('id')->skip(1)->firstOrFail();

        $tea = Product::query()->where('code', 'TEA-500G')->firstOrFail();
        $rice = Product::query()->where('code', 'RICE-25KG')->firstOrFail();
        $soap = Product::query()->where('code', 'SOAP-125G')->firstOrFail();

        $purchase = $purchases->createDraft([
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => $companyCode === 'NORTH' ? 'NW-1001' : 'NS-1001',
            'invoice_date' => now()->toDateString(),
            'notes' => 'Opening purchase',
            'items' => [
                ['product_id' => $tea->id, 'quantity' => 10, 'unit_cost_paise' => 16000],
                ['product_id' => $soap->id, 'quantity' => 12, 'unit_cost_paise' => 3000],
            ],
        ]);
        $purchases->post($purchase);

        $this->placeSale($orders, $calculator, $customer, [
            ['product' => $tea, 'quantity' => $companyCode === 'NORTH' ? 2 : 3],
            ['product' => $rice, 'quantity' => 1],
        ]);

        $this->placeSale($orders, $calculator, $secondCustomer, [
            ['product' => $soap, 'quantity' => $companyCode === 'NORTH' ? 4 : 2],
        ]);
    }

    /**
     * @param  list<array{product: Product, quantity: int}>  $items
     */
    private function placeSale(
        OrderService $orders,
        InvoiceCalculator $calculator,
        Customer $customer,
        array $items,
    ): void {
        $lines = collect($items)->map(fn (array $item): array => [
            'product_id' => $item['product']->id,
            'product_code' => $item['product']->code,
            'product_name' => $item['product']->name,
            'quantity' => $item['quantity'],
            'unit_price_paise' => $item['product']->unit_price_paise,
            'tax_percent' => $item['product']->tax_percent,
        ])->all();

        $totals = $calculator->calculate($lines);

        $orders->place([
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'items' => collect($items)->map(fn (array $item): array => [
                'product_id' => $item['product']->id,
                'quantity' => $item['quantity'],
            ])->all(),
            'amount_received' => $totals['grand_total_paise'],
        ]);
    }
}
