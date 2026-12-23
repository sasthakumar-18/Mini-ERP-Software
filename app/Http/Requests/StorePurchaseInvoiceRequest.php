<?php

namespace App\Http\Requests;

use App\Models\PurchaseInvoice;
use App\Services\CurrentCompany;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PurchaseInvoice::class) ?? false;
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
                Rule::exists('vendors', 'id')->whereNull('deleted_at'),
            ],
            'vendor_bill_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('purchase_invoices', 'vendor_bill_number')
                    ->where(fn (Builder $query) => $query
                        ->where('company_id', app(CurrentCompany::class)->requireId())
                        ->where('vendor_id', $this->integer('vendor_id'))),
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
            'items.*.unit_cost' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vendor_bill_number.unique' => 'This vendor bill number is already used for the selected vendor.',
            'items.*.unit_cost.regex' => 'Enter the unit cost in rupees, with up to two decimal places.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'vendor_bill_number' => $this->filled('vendor_bill_number') ? $this->input('vendor_bill_number') : null,
            'notes' => $this->filled('notes') ? $this->input('notes') : null,
        ]);
    }

    /**
     * @return array{
     *     vendor_id: int,
     *     vendor_bill_number: string|null,
     *     invoice_date: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: int, unit_cost_paise: int}>
     * }
     */
    public function invoiceAttributes(): array
    {
        $validated = $this->validated();

        return [
            'vendor_id' => (int) $validated['vendor_id'],
            'vendor_bill_number' => $validated['vendor_bill_number'] ?? null,
            'invoice_date' => $validated['invoice_date'],
            'notes' => $validated['notes'] ?? null,
            'items' => array_map(fn (array $item): array => [
                'product_id' => (int) $item['product_id'],
                'quantity' => (int) $item['quantity'],
                'unit_cost_paise' => Money::rupeesToPaise($item['unit_cost']) ?? 0,
            ], $validated['items']),
        ];
    }
}
