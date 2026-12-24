<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
use App\Services\CurrentCompany;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSalesReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SalesReceipt::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->where(
                    fn ($query) => $query
                        ->where('company_id', app(CurrentCompany::class)->requireId())
                        ->whereNull('deleted_at')
                ),
            ],
            'receipt_date' => ['required', 'date'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:100'],
            'amount_received' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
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
            'amount_received.regex' => 'Enter the amount received in rupees, with up to two decimal places.',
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

                $amountPaise = Money::rupeesToPaise((string) $this->input('amount_received')) ?? 0;

                if ($amountPaise <= 0) {
                    $validator->errors()->add('amount_received', 'Amount received must be greater than zero.');

                    return;
                }

                $customer = Customer::query()->find($this->integer('customer_id'));

                if ($customer === null) {
                    $validator->errors()->add('customer_id', 'The selected customer is invalid.');

                    return;
                }

                $allocatedPaise = 0;

                foreach ($this->input('allocations', []) as $index => $allocation) {
                    $invoiceId = (int) ($allocation['invoice_id'] ?? 0);
                    $allocationPaise = Money::rupeesToPaise((string) ($allocation['amount'] ?? '')) ?? 0;

                    if ($allocationPaise <= 0) {
                        continue;
                    }

                    $invoice = SalesInvoice::query()->find($invoiceId);

                    if ($invoice === null || (int) $invoice->customer_id !== (int) $customer->id) {
                        $validator->errors()->add(
                            "allocations.$index.invoice_id",
                            'Each allocation must belong to the selected customer.',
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
                    $validator->errors()->add('allocations', 'Allocated amount cannot exceed the amount received.');
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'reference' => $this->filled('reference') ? trim($this->string('reference')->toString()) : null,
            'notes' => $this->filled('notes') ? $this->input('notes') : null,
            'amount_received' => $this->filled('amount_received') ? trim($this->string('amount_received')->toString()) : null,
        ]);
    }

    /**
     * @return array{
     *     customer_id: int,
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
            'customer_id' => (int) $validated['customer_id'],
            'receipt_date' => $validated['receipt_date'],
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
            'amount_paise' => Money::rupeesToPaise($validated['amount_received']) ?? 0,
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
