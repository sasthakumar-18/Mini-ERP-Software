<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->backfillSalesInvoices();
        $this->backfillPurchaseInvoices();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('sales_invoices')->update([
            'paid_paise' => 0,
            'credited_paise' => 0,
        ]);

        DB::table('purchase_invoices')->update([
            'paid_paise' => 0,
            'debited_paise' => 0,
        ]);
    }

    private function backfillSalesInvoices(): void
    {
        $salesInvoiceType = 'App\\Models\\SalesInvoice';

        DB::table('sales_invoices')
            ->orderBy('id')
            ->chunkById(100, function ($invoices) use ($salesInvoiceType): void {
                foreach ($invoices as $invoice) {
                    $paidPaise = (int) DB::table('payments')
                        ->where('payable_type', $salesInvoiceType)
                        ->where('payable_id', $invoice->id)
                        ->whereNull('reversed_at')
                        ->sum('amount_paise');

                    $creditedPaise = (int) DB::table('credit_notes')
                        ->where('sales_invoice_id', $invoice->id)
                        ->where('status', 'posted')
                        ->whereNull('deleted_at')
                        ->sum('total_paise');

                    DB::table('sales_invoices')
                        ->where('id', $invoice->id)
                        ->update([
                            'paid_paise' => $paidPaise,
                            'credited_paise' => $creditedPaise,
                            'payment_status' => $this->paymentStatus(
                                (int) $invoice->grand_total_paise,
                                $paidPaise,
                                $creditedPaise,
                            ),
                        ]);
                }
            });
    }

    private function backfillPurchaseInvoices(): void
    {
        $purchaseInvoiceType = 'App\\Models\\PurchaseInvoice';

        DB::table('purchase_invoices')
            ->orderBy('id')
            ->chunkById(100, function ($invoices) use ($purchaseInvoiceType): void {
                foreach ($invoices as $invoice) {
                    $paidPaise = (int) DB::table('payments')
                        ->where('payable_type', $purchaseInvoiceType)
                        ->where('payable_id', $invoice->id)
                        ->whereNull('reversed_at')
                        ->sum('amount_paise');

                    $debitedPaise = (int) DB::table('debit_notes')
                        ->where('purchase_invoice_id', $invoice->id)
                        ->where('status', 'posted')
                        ->whereNull('deleted_at')
                        ->sum('total_paise');

                    DB::table('purchase_invoices')
                        ->where('id', $invoice->id)
                        ->update([
                            'paid_paise' => $paidPaise,
                            'debited_paise' => $debitedPaise,
                            'payment_status' => $this->paymentStatus(
                                (int) $invoice->grand_total_paise,
                                $paidPaise,
                                $debitedPaise,
                            ),
                        ]);
                }
            });
    }

    private function paymentStatus(int $grandTotalPaise, int $paidPaise, int $creditedOrDebitedPaise): string
    {
        $balancePaise = max(0, $grandTotalPaise - $creditedOrDebitedPaise - $paidPaise);

        if ($paidPaise + $creditedOrDebitedPaise === 0) {
            return 'unpaid';
        }

        if ($balancePaise === 0) {
            return 'paid';
        }

        return 'partial';
    }
};
