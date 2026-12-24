<?php

namespace Database\Seeders;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
use App\Models\Vendor;
use App\Services\DocumentNumberService;
use App\Services\InvoiceCalculator;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReceiptSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $orders = app(OrderService::class);
        $calculator = app(InvoiceCalculator::class);
        $numbers = app(DocumentNumberService::class);

        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $secondCustomer = Customer::query()->orderBy('id')->skip(1)->firstOrFail();
        $vendor = Vendor::query()->orderBy('id')->firstOrFail();
        $secondVendor = Vendor::query()->orderBy('id')->skip(1)->firstOrFail();
        $salt = Product::query()->where('code', 'SALT-1KG')->firstOrFail();

        $unpaidSale = $this->placeUnpaidSale($orders, $calculator, $customer, $salt);
        $purchase = PurchaseInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->orderBy('id')
            ->firstOrFail();

        $salesPartialPaise = intdiv($unpaidSale->grand_total_paise, 2);
        $purchasePartialPaise = intdiv($purchase->grand_total_paise, 2);

        $this->seedSalesReceipt(
            $numbers,
            $customer,
            PaymentMethod::Upi,
            $salesPartialPaise,
            $salesPartialPaise,
            0,
            $unpaidSale,
            $salesPartialPaise,
            'Partial collection against unpaid sale',
        );

        $unpaidSale->refresh();

        $this->seedSalesReceipt(
            $numbers,
            $customer,
            PaymentMethod::Cash,
            $unpaidSale->balance_paise,
            $unpaidSale->balance_paise,
            0,
            $unpaidSale,
            $unpaidSale->balance_paise,
            'Balance collection against unpaid sale',
        );

        $this->seedSalesReceipt(
            $numbers,
            $secondCustomer,
            PaymentMethod::Bank,
            25000,
            0,
            25000,
            null,
            0,
            'Customer advance with no invoice allocation',
        );

        $this->seedPurchaseReceipt(
            $numbers,
            $vendor,
            PaymentMethod::Bank,
            $purchasePartialPaise,
            $purchasePartialPaise,
            0,
            $purchase,
            $purchasePartialPaise,
            'Partial payment against opening purchase',
        );

        $purchase->refresh();

        $this->seedPurchaseReceipt(
            $numbers,
            $vendor,
            PaymentMethod::Cheque,
            $purchase->balance_paise,
            $purchase->balance_paise,
            0,
            $purchase,
            $purchase->balance_paise,
            'Balance payment against opening purchase',
        );

        $this->seedPurchaseReceipt(
            $numbers,
            $secondVendor,
            PaymentMethod::Upi,
            18000,
            0,
            18000,
            null,
            0,
            'Vendor advance with no invoice allocation',
        );
    }

    private function placeUnpaidSale(
        OrderService $orders,
        InvoiceCalculator $calculator,
        Customer $customer,
        Product $product,
    ): SalesInvoice {
        $lines = [[
            'product_id' => $product->id,
            'product_code' => $product->code,
            'product_name' => $product->name,
            'quantity' => 2,
            'unit_price_paise' => $product->unit_price_paise,
            'tax_percent' => $product->tax_percent,
        ]];

        $calculator->calculate($lines);

        $result = $orders->place([
            'customer_email' => $customer->email,
            'customer_name' => $customer->name,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'amount_received' => 0,
            'payment_status' => PaymentStatus::Unpaid->value,
        ]);

        return $result['invoice'];
    }

    private function seedSalesReceipt(
        DocumentNumberService $numbers,
        Customer $customer,
        PaymentMethod $method,
        int $amountPaise,
        int $allocatedPaise,
        int $unallocatedPaise,
        ?SalesInvoice $invoice,
        int $allocationPaise,
        string $notes,
    ): void {
        DB::transaction(function () use (
            $numbers,
            $customer,
            $method,
            $amountPaise,
            $allocatedPaise,
            $unallocatedPaise,
            $invoice,
            $allocationPaise,
            $notes,
        ): void {
            $receipt = SalesReceipt::query()->create([
                'receipt_number' => $numbers->next(NumberSequenceType::SalesReceipt),
                'customer_id' => $customer->id,
                'receipt_date' => now()->toDateString(),
                'method' => $method,
                'reference' => $method === PaymentMethod::Cash ? null : 'SEED-'.$method->value,
                'amount_paise' => $amountPaise,
                'allocated_paise' => $allocatedPaise,
                'unallocated_paise' => $unallocatedPaise,
                'status' => ReceiptStatus::Posted,
                'notes' => $notes,
            ]);

            if ($invoice !== null && $allocationPaise > 0) {
                $this->allocate($receipt, $invoice, $allocationPaise, $method);
                $this->refreshSalesInvoiceBalance($invoice);
            }
        });
    }

    private function seedPurchaseReceipt(
        DocumentNumberService $numbers,
        Vendor $vendor,
        PaymentMethod $method,
        int $amountPaise,
        int $allocatedPaise,
        int $unallocatedPaise,
        ?PurchaseInvoice $invoice,
        int $allocationPaise,
        string $notes,
    ): void {
        DB::transaction(function () use (
            $numbers,
            $vendor,
            $method,
            $amountPaise,
            $allocatedPaise,
            $unallocatedPaise,
            $invoice,
            $allocationPaise,
            $notes,
        ): void {
            $receipt = PurchaseReceipt::query()->create([
                'receipt_number' => $numbers->next(NumberSequenceType::PurchaseReceipt),
                'vendor_id' => $vendor->id,
                'receipt_date' => now()->toDateString(),
                'method' => $method,
                'reference' => $method === PaymentMethod::Cash ? null : 'SEED-'.$method->value,
                'amount_paise' => $amountPaise,
                'allocated_paise' => $allocatedPaise,
                'unallocated_paise' => $unallocatedPaise,
                'status' => ReceiptStatus::Posted,
                'notes' => $notes,
            ]);

            if ($invoice !== null && $allocationPaise > 0) {
                $this->allocate($receipt, $invoice, $allocationPaise, $method);
                $this->refreshPurchaseInvoiceBalance($invoice);
            }
        });
    }

    private function allocate(
        Model $receipt,
        SalesInvoice|PurchaseInvoice $invoice,
        int $allocationPaise,
        PaymentMethod $method,
    ): void {
        Payment::query()->create([
            'payable_type' => $invoice::class,
            'payable_id' => $invoice->id,
            'receipt_type' => $receipt::class,
            'receipt_id' => $receipt->id,
            'amount_paise' => $allocationPaise,
            'method' => $method,
            'reference' => $receipt->getAttribute('reference'),
            'paid_at' => now(),
        ]);
    }

    private function refreshSalesInvoiceBalance(SalesInvoice $invoice): void
    {
        $paidPaise = (int) $invoice->payments()->whereNull('reversed_at')->sum('amount_paise');
        $creditedPaise = (int) $invoice->credited_paise;

        $invoice->update([
            'paid_paise' => $paidPaise,
            'payment_status' => $this->paymentStatus($invoice->grand_total_paise, $paidPaise, $creditedPaise),
        ]);
    }

    private function refreshPurchaseInvoiceBalance(PurchaseInvoice $invoice): void
    {
        $paidPaise = (int) $invoice->payments()->whereNull('reversed_at')->sum('amount_paise');
        $debitedPaise = (int) $invoice->debited_paise;

        $invoice->update([
            'paid_paise' => $paidPaise,
            'payment_status' => $this->paymentStatus($invoice->grand_total_paise, $paidPaise, $debitedPaise),
        ]);
    }

    private function paymentStatus(int $grandTotalPaise, int $paidPaise, int $creditedOrDebitedPaise): PaymentStatus
    {
        $balancePaise = max(0, $grandTotalPaise - $creditedOrDebitedPaise - $paidPaise);

        if ($paidPaise + $creditedOrDebitedPaise === 0) {
            return PaymentStatus::Unpaid;
        }

        if ($balancePaise === 0) {
            return PaymentStatus::Paid;
        }

        return PaymentStatus::Partial;
    }
}
