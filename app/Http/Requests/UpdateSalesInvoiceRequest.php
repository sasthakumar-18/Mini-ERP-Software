<?php

namespace App\Http\Requests;

use App\Models\SalesInvoice;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSalesInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('salesInvoice');

        return $invoice instanceof SalesInvoice
            && $invoice->canBeEdited()
            && ($this->user()?->can('update', $invoice) ?? false);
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
                Rule::exists('customers', 'id')->whereNull('deleted_at'),
            ],
            'invoice_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->whereNull('deleted_at'),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'amount_received' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount_received.regex' => 'Enter the amount received in rupees, with up to two decimal places.',
            'items.*.unit_price.regex' => 'Enter the rate in rupees, with up to two decimal places.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'notes' => $this->filled('notes') ? $this->input('notes') : null,
            'amount_received' => $this->filled('amount_received') ? $this->input('amount_received') : '0',
        ]);
    }

    /**
     * @return array{
     *     customer_id: int,
     *     invoice_date: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: int, unit_price_paise?: int}>,
     *     amount_received_paise: int
     * }
     */
    public function invoiceAttributes(): array
    {
        $validated = $this->validated();

        return [
            'customer_id' => (int) $validated['customer_id'],
            'invoice_date' => $validated['invoice_date'],
            'notes' => $validated['notes'] ?? null,
            'items' => array_map(function (array $item): array {
                $line = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                ];

                if (filled($item['unit_price'] ?? null)) {
                    $line['unit_price_paise'] = Money::rupeesToPaise($item['unit_price']) ?? 0;
                }

                return $line;
            }, $validated['items']),
            'amount_received_paise' => Money::rupeesToPaise($validated['amount_received']) ?? 0,
        ];
    }
}
