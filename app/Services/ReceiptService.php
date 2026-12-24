<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Exceptions\InvalidReceiptException;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ReceiptService
{
    public function __construct(
        private DocumentNumberService $numbers,
        private InvoiceBalanceService $balances,
    ) {}

    /**
     * @return Collection<int, SalesInvoice>|Collection<int, PurchaseInvoice>
     */
    public function unpaidInvoices(Customer|Vendor $party): Collection
    {
        $invoices = $party instanceof Customer
            ? $this->unpaidSalesInvoices($party)
            : $this->unpaidPurchaseInvoices($party);

        return $invoices->each(function (SalesInvoice|PurchaseInvoice $invoice): void {
            $invoice->setAttribute('days_overdue', $this->balances->daysOverdue($invoice->due_date));
        });
    }

    /**
     * @return list<array{invoice_id: int, invoice_number: string, due_date: string|null, days_overdue: int, balance_paise: int, amount_paise: int}>
     */
    public function suggestAllocation(Customer|Vendor $party, int $amountPaise): array
    {
        if ($amountPaise <= 0) {
            throw new InvalidReceiptException('Receipt amount must be greater than zero.');
        }

        $remainingPaise = $amountPaise;
        $suggestions = [];

        foreach ($this->unpaidInvoices($party) as $invoice) {
            if ($remainingPaise <= 0) {
                break;
            }

            $allocationPaise = min($remainingPaise, $invoice->balance_paise);

            if ($allocationPaise <= 0) {
                continue;
            }

            $suggestions[] = [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'due_date' => $invoice->due_date?->toDateString(),
                'days_overdue' => (int) $invoice->getAttribute('days_overdue'),
                'balance_paise' => $invoice->balance_paise,
                'amount_paise' => $allocationPaise,
            ];

            $remainingPaise -= $allocationPaise;
        }

        return $suggestions;
    }

    /**
     * @param  array{
     *     customer_id?: int,
     *     vendor_id?: int,
     *     receipt_date: string,
     *     method: PaymentMethod|string,
     *     reference?: string|null,
     *     amount_paise: int,
     *     notes?: string|null,
     *     allocations?: list<array{invoice_id: int, amount_paise: int}>
     * }  $data
     */
    public function create(array $data): SalesReceipt|PurchaseReceipt
    {
        return DB::transaction(function () use ($data): SalesReceipt|PurchaseReceipt {
            $party = $this->lockParty($data);
            $amountPaise = (int) $data['amount_paise'];

            if ($amountPaise <= 0) {
                throw new InvalidReceiptException('Receipt amount must be greater than zero.');
            }

            $allocations = $this->normalizedAllocations($data['allocations'] ?? []);
            $allocatedPaise = $this->allocatedTotal($allocations);

            if ($allocatedPaise > $amountPaise) {
                throw new InvalidReceiptException('Allocated amount cannot exceed the receipt amount.');
            }

            $invoices = $this->lockInvoicesForParty($party, array_keys($allocations));
            $this->assertAllocationsFitBalances($invoices, $allocations);

            $method = $this->paymentMethod($data['method']);
            $unallocatedPaise = $amountPaise - $allocatedPaise;
            $receipt = $this->storeReceipt($party, $data, $method, $amountPaise, $allocatedPaise, $unallocatedPaise);

            foreach ($allocations as $invoiceId => $allocationPaise) {
                $invoice = $invoices->get($invoiceId);
                $this->createAllocationPayment($receipt, $invoice, $allocationPaise, $method, $data['reference'] ?? null, $data['receipt_date']);
                $this->refreshInvoice($invoice);
            }

            return $this->loadReceipt($receipt);
        });
    }

    public function cancel(SalesReceipt|PurchaseReceipt $receipt, string $reason): SalesReceipt|PurchaseReceipt
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new InvalidReceiptException('A cancel reason is required.');
        }

        return DB::transaction(function () use ($receipt, $reason): SalesReceipt|PurchaseReceipt {
            $locked = $this->lockReceipt($receipt);

            if ($locked->status === ReceiptStatus::Cancelled) {
                throw new InvalidReceiptException('This receipt is already cancelled.');
            }

            if ($locked->status !== ReceiptStatus::Posted) {
                throw new InvalidReceiptException('Only posted receipts can be cancelled.');
            }

            $payments = $locked->payments()->whereNull('reversed_at')->get();
            $invoiceIds = $payments->pluck('payable_id')->unique()->sort()->values()->all();
            $invoices = $this->lockInvoicesByIds($locked, $invoiceIds);

            foreach ($payments as $payment) {
                $payment->update(['reversed_at' => now()]);
            }

            foreach ($invoices as $invoice) {
                $this->refreshInvoice($invoice);
            }

            $locked->update([
                'status' => ReceiptStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $this->loadReceipt($locked);
        });
    }

    /**
     * @param  list<array{invoice_id: int, amount_paise: int}>  $allocations
     */
    public function allocateAdvance(SalesReceipt|PurchaseReceipt $receipt, array $allocations): SalesReceipt|PurchaseReceipt
    {
        return DB::transaction(function () use ($receipt, $allocations): SalesReceipt|PurchaseReceipt {
            $locked = $this->lockReceipt($receipt);

            if ($locked->status !== ReceiptStatus::Posted) {
                throw new InvalidReceiptException('Only posted receipts can receive advance allocations.');
            }

            $normalized = $this->normalizedAllocations($allocations);

            if ($normalized === []) {
                throw new InvalidReceiptException('Add at least one allocation.');
            }

            $allocatedNowPaise = $this->allocatedTotal($normalized);

            if ($allocatedNowPaise > (int) $locked->unallocated_paise) {
                throw new InvalidReceiptException('Allocated amount cannot exceed the unallocated advance.');
            }

            $party = $this->partyForReceipt($locked);
            $invoices = $this->lockInvoicesForParty($party, array_keys($normalized));
            $this->assertAllocationsFitBalances($invoices, $normalized);

            foreach ($normalized as $invoiceId => $allocationPaise) {
                $invoice = $invoices->get($invoiceId);
                $this->createAllocationPayment(
                    $locked,
                    $invoice,
                    $allocationPaise,
                    $locked->method,
                    $locked->reference,
                    $locked->receipt_date->toDateString(),
                );
                $this->refreshInvoice($invoice);
            }

            $locked->update([
                'allocated_paise' => (int) $locked->allocated_paise + $allocatedNowPaise,
                'unallocated_paise' => (int) $locked->unallocated_paise - $allocatedNowPaise,
            ]);

            return $this->loadReceipt($locked);
        });
    }

    /**
     * @return Collection<int, SalesInvoice>
     */
    private function unpaidSalesInvoices(Customer $customer): Collection
    {
        return SalesInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('status', DocumentStatus::Posted)
            ->whereRaw('grand_total_paise - credited_paise - paid_paise > 0')
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, PurchaseInvoice>
     */
    private function unpaidPurchaseInvoices(Vendor $vendor): Collection
    {
        return PurchaseInvoice::query()
            ->where('vendor_id', $vendor->id)
            ->where('status', DocumentStatus::Posted)
            ->whereRaw('grand_total_paise - debited_paise - paid_paise > 0')
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{customer_id?: int, vendor_id?: int}  $data
     */
    private function lockParty(array $data): Customer|Vendor
    {
        $customerId = $data['customer_id'] ?? null;
        $vendorId = $data['vendor_id'] ?? null;

        if (($customerId === null) === ($vendorId === null)) {
            throw new InvalidReceiptException('Select either a customer or a vendor for this receipt.');
        }

        if ($customerId !== null) {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();

            if ($customer === null) {
                throw new InvalidReceiptException('The selected customer is invalid.');
            }

            return $customer;
        }

        $vendor = Vendor::query()->whereKey($vendorId)->lockForUpdate()->first();

        if ($vendor === null) {
            throw new InvalidReceiptException('The selected vendor is invalid.');
        }

        return $vendor;
    }

    /**
     * @param  list<array{invoice_id?: mixed, amount_paise?: mixed}>  $allocations
     * @return array<int, int>
     */
    private function normalizedAllocations(array $allocations): array
    {
        $normalized = [];

        foreach ($allocations as $allocation) {
            $invoiceId = (int) ($allocation['invoice_id'] ?? 0);
            $amountPaise = (int) ($allocation['amount_paise'] ?? 0);

            if ($invoiceId <= 0) {
                throw new InvalidReceiptException('Each allocation must reference an invoice.');
            }

            if ($amountPaise <= 0) {
                throw new InvalidReceiptException('Each allocation amount must be greater than zero.');
            }

            $normalized[$invoiceId] = ($normalized[$invoiceId] ?? 0) + $amountPaise;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array<int, int>  $allocations
     */
    private function allocatedTotal(array $allocations): int
    {
        return array_sum($allocations);
    }

    /**
     * @param  list<int>  $invoiceIds
     * @return Collection<int, SalesInvoice>|Collection<int, PurchaseInvoice>
     */
    private function lockInvoicesForParty(Customer|Vendor $party, array $invoiceIds): Collection
    {
        if ($invoiceIds === []) {
            return new Collection;
        }

        sort($invoiceIds);

        $invoices = $party instanceof Customer
            ? SalesInvoice::query()->whereIn('id', $invoiceIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')
            : PurchaseInvoice::query()->whereIn('id', $invoiceIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($invoiceIds as $invoiceId) {
            $invoice = $invoices->get($invoiceId);

            if ($invoice === null) {
                throw new InvalidReceiptException('One or more allocated invoices could not be found.');
            }

            if ($invoice->status !== DocumentStatus::Posted) {
                throw new InvalidReceiptException("Invoice {$invoice->invoice_number} is not posted and cannot receive a payment.");
            }

            $partyId = $party instanceof Customer ? $invoice->customer_id : $invoice->vendor_id;

            if ((int) $partyId !== (int) $party->id) {
                throw new InvalidReceiptException("Invoice {$invoice->invoice_number} does not belong to the selected party.");
            }

            if ($invoice->balance_paise <= 0) {
                throw new InvalidReceiptException("Invoice {$invoice->invoice_number} has no outstanding balance.");
            }
        }

        return $invoices;
    }

    /**
     * @param  list<int>  $invoiceIds
     * @return Collection<int, SalesInvoice>|Collection<int, PurchaseInvoice>
     */
    private function lockInvoicesByIds(SalesReceipt|PurchaseReceipt $receipt, array $invoiceIds): Collection
    {
        if ($invoiceIds === []) {
            return new Collection;
        }

        sort($invoiceIds);

        return $receipt instanceof SalesReceipt
            ? SalesInvoice::query()->whereIn('id', $invoiceIds)->orderBy('id')->lockForUpdate()->get()
            : PurchaseInvoice::query()->whereIn('id', $invoiceIds)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * @param  Collection<int, SalesInvoice>|Collection<int, PurchaseInvoice>  $invoices
     * @param  array<int, int>  $allocations
     */
    private function assertAllocationsFitBalances(Collection $invoices, array $allocations): void
    {
        foreach ($allocations as $invoiceId => $allocationPaise) {
            $invoice = $invoices->get($invoiceId);

            if ($allocationPaise > $invoice->balance_paise) {
                throw new InvalidReceiptException(
                    "Allocation for invoice {$invoice->invoice_number} cannot exceed the outstanding balance of {$invoice->balance_paise} paise.",
                );
            }
        }
    }

    /**
     * @param  array{receipt_date: string, reference?: string|null, notes?: string|null}  $data
     */
    private function storeReceipt(
        Customer|Vendor $party,
        array $data,
        PaymentMethod $method,
        int $amountPaise,
        int $allocatedPaise,
        int $unallocatedPaise,
    ): SalesReceipt|PurchaseReceipt {
        $year = (int) date('Y', strtotime($data['receipt_date']));

        if ($party instanceof Customer) {
            return SalesReceipt::query()->create([
                'receipt_number' => $this->numbers->next(NumberSequenceType::SalesReceipt, $year),
                'customer_id' => $party->id,
                'receipt_date' => $data['receipt_date'],
                'method' => $method,
                'reference' => $data['reference'] ?? null,
                'amount_paise' => $amountPaise,
                'allocated_paise' => $allocatedPaise,
                'unallocated_paise' => $unallocatedPaise,
                'status' => ReceiptStatus::Posted,
                'notes' => $data['notes'] ?? null,
            ]);
        }

        return PurchaseReceipt::query()->create([
            'receipt_number' => $this->numbers->next(NumberSequenceType::PurchaseReceipt, $year),
            'vendor_id' => $party->id,
            'receipt_date' => $data['receipt_date'],
            'method' => $method,
            'reference' => $data['reference'] ?? null,
            'amount_paise' => $amountPaise,
            'allocated_paise' => $allocatedPaise,
            'unallocated_paise' => $unallocatedPaise,
            'status' => ReceiptStatus::Posted,
            'notes' => $data['notes'] ?? null,
        ]);
    }

    private function createAllocationPayment(
        SalesReceipt|PurchaseReceipt $receipt,
        SalesInvoice|PurchaseInvoice $invoice,
        int $allocationPaise,
        PaymentMethod $method,
        ?string $reference,
        string $paidAt,
    ): Payment {
        return Payment::query()->create([
            'payable_type' => $invoice::class,
            'payable_id' => $invoice->id,
            'receipt_type' => $receipt::class,
            'receipt_id' => $receipt->id,
            'amount_paise' => $allocationPaise,
            'method' => $method,
            'reference' => $reference,
            'paid_at' => $paidAt,
        ]);
    }

    private function refreshInvoice(SalesInvoice|PurchaseInvoice $invoice): void
    {
        if ($invoice instanceof SalesInvoice) {
            $this->balances->refreshSalesInvoice($invoice);

            return;
        }

        $this->balances->refreshPurchaseInvoice($invoice);
    }

    private function lockReceipt(SalesReceipt|PurchaseReceipt $receipt): SalesReceipt|PurchaseReceipt
    {
        $locked = $receipt::query()->whereKey($receipt->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw new InvalidReceiptException('The selected receipt could not be found.');
        }

        return $locked;
    }

    private function partyForReceipt(SalesReceipt|PurchaseReceipt $receipt): Customer|Vendor
    {
        if ($receipt instanceof SalesReceipt) {
            $customer = Customer::query()->whereKey($receipt->customer_id)->lockForUpdate()->first();

            if ($customer === null) {
                throw new InvalidReceiptException('The selected customer is invalid.');
            }

            return $customer;
        }

        $vendor = Vendor::query()->whereKey($receipt->vendor_id)->lockForUpdate()->first();

        if ($vendor === null) {
            throw new InvalidReceiptException('The selected vendor is invalid.');
        }

        return $vendor;
    }

    private function loadReceipt(SalesReceipt|PurchaseReceipt $receipt): SalesReceipt|PurchaseReceipt
    {
        $receipt->refresh();

        if ($receipt instanceof SalesReceipt) {
            return $receipt->load(['customer', 'payments']);
        }

        return $receipt->load(['vendor', 'payments']);
    }

    private function paymentMethod(PaymentMethod|string $method): PaymentMethod
    {
        if ($method instanceof PaymentMethod) {
            return $method;
        }

        $resolved = PaymentMethod::tryFrom($method);

        if ($resolved === null) {
            throw new InvalidReceiptException('The selected payment method is invalid.');
        }

        return $resolved;
    }
}
