<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\ReceiptStatus;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DebitNote;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
use App\Models\Vendor;
use App\Support\Money;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartyStatementService
{
    /**
     * @return array{outstanding_paise: int, advance_paise: int}
     */
    public function customerBalances(Customer $customer): array
    {
        return [
            'outstanding_paise' => $this->salesOutstandingPaise($customer),
            'advance_paise' => (int) SalesReceipt::query()
                ->where('customer_id', $customer->id)
                ->where('status', ReceiptStatus::Posted)
                ->sum('unallocated_paise'),
        ];
    }

    /**
     * @return array{outstanding_paise: int, advance_paise: int}
     */
    public function vendorBalances(Vendor $vendor): array
    {
        return [
            'outstanding_paise' => $this->purchaseOutstandingPaise($vendor),
            'advance_paise' => (int) PurchaseReceipt::query()
                ->where('vendor_id', $vendor->id)
                ->where('status', ReceiptStatus::Posted)
                ->sum('unallocated_paise'),
        ];
    }

    /**
     * @return Collection<int, array{
     *     date: string|null,
     *     type: string,
     *     number: string,
     *     debit_paise: int,
     *     credit_paise: int,
     *     balance_paise: int,
     *     url: string|null
     * }>
     */
    public function customerStatement(Customer $customer): Collection
    {
        $rows = collect();

        SalesInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('status', DocumentStatus::Posted)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->each(function (SalesInvoice $invoice) use ($rows): void {
                $rows->push([
                    'sort_date' => $invoice->invoice_date?->toDateString() ?? '',
                    'sort_type' => 1,
                    'sort_id' => $invoice->id,
                    'date' => $invoice->invoice_date?->toDateString(),
                    'type' => 'Invoice',
                    'number' => $invoice->invoice_number,
                    'debit_paise' => (int) $invoice->grand_total_paise,
                    'credit_paise' => 0,
                    'url' => route('sales.invoices.show', $invoice),
                ]);
            });

        CreditNote::query()
            ->where('customer_id', $customer->id)
            ->where('status', DocumentStatus::Posted)
            ->orderBy('note_date')
            ->orderBy('id')
            ->get()
            ->each(function (CreditNote $note) use ($rows): void {
                $rows->push([
                    'sort_date' => $note->note_date?->toDateString() ?? '',
                    'sort_type' => 2,
                    'sort_id' => $note->id,
                    'date' => $note->note_date?->toDateString(),
                    'type' => 'Credit note',
                    'number' => $note->note_number,
                    'debit_paise' => 0,
                    'credit_paise' => (int) $note->total_paise,
                    'url' => route('sales.credit-notes.show', $note),
                ]);
            });

        SalesReceipt::query()
            ->where('customer_id', $customer->id)
            ->where('status', ReceiptStatus::Posted)
            ->orderBy('receipt_date')
            ->orderBy('id')
            ->get()
            ->each(function (SalesReceipt $receipt) use ($rows): void {
                $rows->push([
                    'sort_date' => $receipt->receipt_date?->toDateString() ?? '',
                    'sort_type' => 3,
                    'sort_id' => $receipt->id,
                    'date' => $receipt->receipt_date?->toDateString(),
                    'type' => 'Receipt',
                    'number' => $receipt->receipt_number,
                    'debit_paise' => 0,
                    'credit_paise' => (int) $receipt->amount_paise,
                    'url' => route('sales.receipts.show', $receipt),
                ]);
            });

        $this->appendCounterSalePayments($rows, SalesInvoice::class, $customer->id, 'customer_id', 'sales.invoices.show');

        return $this->withRunningBalance($rows);
    }

    /**
     * @return Collection<int, array{
     *     date: string|null,
     *     type: string,
     *     number: string,
     *     debit_paise: int,
     *     credit_paise: int,
     *     balance_paise: int,
     *     url: string|null
     * }>
     */
    public function vendorStatement(Vendor $vendor): Collection
    {
        $rows = collect();

        PurchaseInvoice::query()
            ->where('vendor_id', $vendor->id)
            ->where('status', DocumentStatus::Posted)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->each(function (PurchaseInvoice $invoice) use ($rows): void {
                $rows->push([
                    'sort_date' => $invoice->invoice_date?->toDateString() ?? '',
                    'sort_type' => 1,
                    'sort_id' => $invoice->id,
                    'date' => $invoice->invoice_date?->toDateString(),
                    'type' => 'Invoice',
                    'number' => $invoice->invoice_number,
                    'debit_paise' => (int) $invoice->grand_total_paise,
                    'credit_paise' => 0,
                    'url' => route('purchases.invoices.show', $invoice),
                ]);
            });

        DebitNote::query()
            ->where('vendor_id', $vendor->id)
            ->where('status', DocumentStatus::Posted)
            ->orderBy('note_date')
            ->orderBy('id')
            ->get()
            ->each(function (DebitNote $note) use ($rows): void {
                $rows->push([
                    'sort_date' => $note->note_date?->toDateString() ?? '',
                    'sort_type' => 2,
                    'sort_id' => $note->id,
                    'date' => $note->note_date?->toDateString(),
                    'type' => 'Debit note',
                    'number' => $note->note_number,
                    'debit_paise' => 0,
                    'credit_paise' => (int) $note->total_paise,
                    'url' => route('purchases.debit-notes.show', $note),
                ]);
            });

        PurchaseReceipt::query()
            ->where('vendor_id', $vendor->id)
            ->where('status', ReceiptStatus::Posted)
            ->orderBy('receipt_date')
            ->orderBy('id')
            ->get()
            ->each(function (PurchaseReceipt $receipt) use ($rows): void {
                $rows->push([
                    'sort_date' => $receipt->receipt_date?->toDateString() ?? '',
                    'sort_type' => 3,
                    'sort_id' => $receipt->id,
                    'date' => $receipt->receipt_date?->toDateString(),
                    'type' => 'Receipt',
                    'number' => $receipt->receipt_number,
                    'debit_paise' => 0,
                    'credit_paise' => (int) $receipt->amount_paise,
                    'url' => route('purchases.receipts.show', $receipt),
                ]);
            });

        $this->appendCounterSalePayments($rows, PurchaseInvoice::class, $vendor->id, 'vendor_id', 'purchases.invoices.show');

        return $this->withRunningBalance($rows);
    }

    public function exportCustomerStatement(Customer $customer): StreamedResponse
    {
        return $this->csvDownload(
            'customer-'.$customer->id.'-statement.csv',
            $this->customerStatement($customer),
        );
    }

    public function exportVendorStatement(Vendor $vendor): StreamedResponse
    {
        return $this->csvDownload(
            'vendor-'.$vendor->id.'-statement.csv',
            $this->vendorStatement($vendor),
        );
    }

    public function salesOutstandingPaise(?Customer $customer = null): int
    {
        return (int) SalesInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->when($customer, fn ($query) => $query->where('customer_id', $customer->id))
            ->selectRaw('COALESCE(SUM(CASE WHEN grand_total_paise - credited_paise - paid_paise > 0 THEN grand_total_paise - credited_paise - paid_paise ELSE 0 END), 0) as outstanding_paise')
            ->value('outstanding_paise');
    }

    public function purchaseOutstandingPaise(?Vendor $vendor = null): int
    {
        return (int) PurchaseInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->when($vendor, fn ($query) => $query->where('vendor_id', $vendor->id))
            ->selectRaw('COALESCE(SUM(CASE WHEN grand_total_paise - debited_paise - paid_paise > 0 THEN grand_total_paise - debited_paise - paid_paise ELSE 0 END), 0) as outstanding_paise')
            ->value('outstanding_paise');
    }

    /**
     * Counter sales store a payment with no receipt. Include those credits so the
     * running balance matches outstanding minus advance.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  class-string<SalesInvoice|PurchaseInvoice>  $invoiceClass
     */
    private function appendCounterSalePayments(
        Collection $rows,
        string $invoiceClass,
        int $partyId,
        string $partyColumn,
        string $invoiceRoute,
    ): void {
        Payment::query()
            ->whereNull('receipt_id')
            ->whereNull('reversed_at')
            ->whereHasMorph('payable', [$invoiceClass], function ($query) use ($partyId, $partyColumn): void {
                $query->where($partyColumn, $partyId)
                    ->where('status', DocumentStatus::Posted);
            })
            ->with('payable')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get()
            ->each(function (Payment $payment) use ($rows, $invoiceRoute): void {
                $invoice = $payment->payable;

                if (! $invoice instanceof SalesInvoice && ! $invoice instanceof PurchaseInvoice) {
                    return;
                }

                $rows->push([
                    'sort_date' => $payment->paid_at?->toDateString() ?? $invoice->invoice_date?->toDateString() ?? '',
                    'sort_type' => 4,
                    'sort_id' => $payment->id,
                    'date' => $payment->paid_at?->toDateString() ?? $invoice->invoice_date?->toDateString(),
                    'type' => 'Counter sale',
                    'number' => $invoice->invoice_number,
                    'debit_paise' => 0,
                    'credit_paise' => (int) $payment->amount_paise,
                    'url' => route($invoiceRoute, $invoice),
                ]);
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array{
     *     date: string|null,
     *     type: string,
     *     number: string,
     *     debit_paise: int,
     *     credit_paise: int,
     *     balance_paise: int,
     *     url: string|null
     * }>
     */
    private function withRunningBalance(Collection $rows): Collection
    {
        $balancePaise = 0;

        return $rows
            ->sortBy([
                ['sort_date', 'asc'],
                ['sort_type', 'asc'],
                ['sort_id', 'asc'],
            ])
            ->values()
            ->map(function (array $row) use (&$balancePaise): array {
                $balancePaise += (int) $row['debit_paise'] - (int) $row['credit_paise'];

                return [
                    'date' => $row['date'],
                    'type' => $row['type'],
                    'number' => $row['number'],
                    'debit_paise' => (int) $row['debit_paise'],
                    'credit_paise' => (int) $row['credit_paise'],
                    'balance_paise' => $balancePaise,
                    'url' => $row['url'],
                ];
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function csvDownload(string $filename, Collection $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Date', 'Type', 'Number', 'Debit', 'Credit', 'Balance']);

            foreach ($rows as $row) {
                fputcsv($handle, array_map($this->csvCell(...), [
                    $row['date'],
                    $row['type'],
                    $row['number'],
                    Money::paiseToRupeeInput((int) $row['debit_paise']),
                    Money::paiseToRupeeInput((int) $row['credit_paise']),
                    Money::paiseToRupeeInput((int) $row['balance_paise']),
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function csvCell(mixed $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
