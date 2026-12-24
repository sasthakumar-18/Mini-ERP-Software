<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Enums\PaymentMethod;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StorePurchaseReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PurchaseReceipt::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'vendor_id' => [
                'required',
                'integer',
                Rule::exists('vendors', 'id')->where(
                    fn ($query) => $query
                        ->where('company_id', app(CurrentCompany::class)->requireId())
                        ->whereNull('deleted_at')
                ),
            ],
            'receipt_date' => ['required', 'date'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'amount_paid' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'notes' => ['nullable', 'string'],
            'allocations' => ['nullable', 'array'],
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
            'amount_paid.regex' => 'Enter the amount paid in rupees, with up to two decimal places.',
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
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $amountPaise = Money::rupeesToPaise((string) $this->input('amount_paid')) ?? 0;

                if ($amountPaise <= 0) {
                    $validator->errors()->add('amount_paid', 'Amount paid must be greater than zero.');

                    return;
                }

                $vendor = Vendor::query()->find($this->integer('vendor_id'));

                if ($vendor === null) {
                    $validator->errors()->add('vendor_id', 'The selected vendor is invalid.');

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

                    if ($invoice === null || (int) $invoice->vendor_id !== (int) $vendor->id) {
                        $validator->errors()->add(
                            "allocations.$index.invoice_id",
                            'Each allocation must belong to the selected vendor.',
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

                if ($allocatedPaise > $amountPaise) {
                    $validator->errors()->add('allocations', 'Allocated amount cannot exceed the amount paid.');
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference' => $this->filled('reference') ? trim($this->string('reference')->toString()) : null,
            'notes' => $this->filled('notes') ? $this->input('notes') : null,
            'amount_paid' => $this->filled('amount_paid') ? trim($this->string('amount_paid')->toString()) : null,
        ]);
    }

    /**
     * @return array{
     *     vendor_id: int,
     *     receipt_date: string,
     *     method: string,
     *     reference: string|null,
     *     amount_paise: int,
     *     notes: string|null,
     *     allocations: list<array{invoice_id: int, amount_paise: int}>
     * }
     */
    public function receiptAttributes(): array
    {
        $validated = $this->validated();

        return [
            'vendor_id' => (int) $validated['vendor_id'],
            'receipt_date' => $validated['receipt_date'],
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'amount_paise' => Money::rupeesToPaise($validated['amount_paid']) ?? 0,
            'notes' => $validated['notes'] ?? null,
            'allocations' => collect($validated['allocations'] ?? [])
                ->map(fn (array $allocation): array => [
                    'invoice_id' => (int) $allocation['invoice_id'],
                    'amount_paise' => Money::rupeesToPaise((string) $allocation['amount']) ?? 0,
                ])
                ->filter(fn (array $allocation): bool => $allocation['amount_paise'] > 0)
                ->values()
                ->all(),
        ];
    }
}
