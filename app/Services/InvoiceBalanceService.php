<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Models\CreditNote;
use App\Models\DebitNote;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use Carbon\CarbonInterface;

class InvoiceBalanceService
{
    public function paymentStatus(int $grandTotalPaise, int $paidPaise, int $creditedOrDebitedPaise): PaymentStatus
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

    public function daysOverdue(?CarbonInterface $dueDate, ?CarbonInterface $asOf = null): int
    {
        if ($dueDate === null) {
            return 0;
        }

        $asOf ??= now();
        $days = $dueDate->copy()->startOfDay()->diffInDays($asOf->copy()->startOfDay(), false);

        return max(0, (int) $days);
    }

    public function ageingDays(?CarbonInterface $dueDate, ?CarbonInterface $invoiceDate, ?CarbonInterface $asOf = null): int
    {
        $start = $dueDate ?? $invoiceDate;

        if ($start === null) {
            return 0;
        }

        $asOf ??= now();
        $days = $start->copy()->startOfDay()->diffInDays($asOf->copy()->startOfDay(), false);

        return max(0, (int) $days);
    }

    public function ageingBucket(int $days): string
    {
        if ($days <= 30) {
            return 'days_0_30';
        }

        if ($days <= 60) {
            return 'days_31_60';
        }

        if ($days <= 90) {
            return 'days_61_90';
        }

        return 'days_over_90';
    }

    public function refreshSalesInvoice(SalesInvoice $invoice): SalesInvoice
    {
        $paidPaise = (int) $invoice->payments()->whereNull('reversed_at')->sum('amount_paise');
        $creditedPaise = (int) CreditNote::query()
            ->where('sales_invoice_id', $invoice->id)
            ->where('status', DocumentStatus::Posted)
            ->sum('total_paise');

        $invoice->update([
            'paid_paise' => $paidPaise,
            'credited_paise' => $creditedPaise,
            'payment_status' => $this->paymentStatus(
                (int) $invoice->grand_total_paise,
                $paidPaise,
                $creditedPaise,
            ),
        ]);

        return $invoice->refresh();
    }

    public function refreshPurchaseInvoice(PurchaseInvoice $invoice): PurchaseInvoice
    {
        $paidPaise = (int) $invoice->payments()->whereNull('reversed_at')->sum('amount_paise');
        $debitedPaise = (int) DebitNote::query()
            ->where('purchase_invoice_id', $invoice->id)
            ->where('status', DocumentStatus::Posted)
            ->sum('total_paise');

        $invoice->update([
            'paid_paise' => $paidPaise,
            'debited_paise' => $debitedPaise,
            'payment_status' => $this->paymentStatus(
                (int) $invoice->grand_total_paise,
                $paidPaise,
                $debitedPaise,
            ),
        ]);

        return $invoice->refresh();
    }

    public function salesInvoiceHasActivePayments(SalesInvoice $invoice): bool
    {
        return $invoice->payments()->whereNull('reversed_at')->exists();
    }

    public function purchaseInvoiceHasActivePayments(PurchaseInvoice $invoice): bool
    {
        return $invoice->payments()->whereNull('reversed_at')->exists();
    }
}
