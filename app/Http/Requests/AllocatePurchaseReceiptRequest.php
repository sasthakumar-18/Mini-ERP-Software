<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Enums\ReceiptStatus;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AllocatePurchaseReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $receipt = $this->route('purchaseReceipt');

        return $receipt instanceof PurchaseReceipt
            && ($this->user()?->can('allocate', $receipt) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.invoice_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'allocations.required' => 'Add at least one allocation.',
            'allocations.min' => 'Add at least one allocation.',
            'allocations.*.amount.regex' => 'Enter the allocation in rupees, with up to two decimal places.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $receipt = $this->route('purchaseReceipt');

                if (! $receipt instanceof PurchaseReceipt) {
                    return;
                }

                if ($receipt->status !== ReceiptStatus::Posted) {
                    $validator->errors()->add('allocations', 'Only posted receipts can receive advance allocations.');

                    return;
                }

                if ((int) $receipt->unallocated_paise <= 0) {
                    $validator->errors()->add('allocations', 'This receipt has no unallocated advance.');

                    return;
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $allocatedPaise = 0;

                foreach ($this->input('allocations', []) as $index => $allocation) {
                    $invoiceId = (int) ($allocation['invoice_id'] ?? 0);
                    $allocationPaise = Money::rupeesToPaise((string) ($allocation['amount'] ?? '')) ?? 0;

                    if ($allocationPaise <= 0) {
                        continue;
                    }

                    $invoice = PurchaseInvoice::query()->find($invoiceId);

                    if ($invoice === null || (int) $invoice->vendor_id !== (int) $receipt->vendor_id) {
                        $validator->errors()->add(
                            "allocations.$index.invoice_id",
                            'Each allocation must belong to this receipt\'s vendor.',
                        );

                        continue;
                    }

                    if ($invoice->status !== DocumentStatus::Posted) {
                        $validator->errors()->add(
                            "allocations.$index.invoice_id",
                            "Invoice {$invoice->invoice_number} is not posted and cannot receive a payment.",
                        );

                        continue;
                    }

                    if ($allocationPaise > $invoice->balance_paise) {
                        $validator->errors()->add(
                            "allocations.$index.amount",
                            "Allocation cannot exceed the outstanding balance of {$invoice->invoice_number}.",
                        );
                    }

                    $allocatedPaise += $allocationPaise;
                }

                if ($allocatedPaise <= 0) {
                    $validator->errors()->add('allocations', 'Add at least one allocation.');
                }

                if ($allocatedPaise > (int) $receipt->unallocated_paise) {
                    $validator->errors()->add('allocations', 'Allocated amount cannot exceed the unallocated advance.');
                }
            },
        ];
    }

    /**
     * @return list<array{invoice_id: int, amount_paise: int}>
     */
    public function allocationAttributes(): array
    {
        $validated = $this->validated();

        return collect($validated['allocations'] ?? [])
            ->map(fn (array $allocation): array => [
                'invoice_id' => (int) $allocation['invoice_id'],
                'amount_paise' => Money::rupeesToPaise((string) $allocation['amount']) ?? 0,
            ])
            ->filter(fn (array $allocation): bool => $allocation['amount_paise'] > 0)
            ->values()
            ->all();
    }
}
