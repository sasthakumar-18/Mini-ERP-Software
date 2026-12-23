<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Models\CreditNote;
use App\Models\SalesInvoice;
use App\Services\CreditNoteService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CreditNote::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sales_invoice_id' => [
                'required',
                'integer',
                Rule::exists('sales_invoices', 'id')->whereNull('deleted_at'),
            ],
            'note_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sales_invoice_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(CreditNoteService $notes): array
    {
        return [
            function (Validator $validator) use ($notes): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $invoice = SalesInvoice::query()
                    ->with('items')
                    ->find($this->integer('sales_invoice_id'));

                if ($invoice === null || $invoice->status !== DocumentStatus::Posted) {
                    $validator->errors()->add(
                        'sales_invoice_id',
                        'Credit notes can only be created against a posted sales invoice.',
                    );

                    return;
                }

                $remaining = $notes->remainingQuantities($invoice);
                $invoiceItemIds = $invoice->items->pluck('id')->all();
                $hasReturnQuantity = false;
                $requestedByItem = [];

                foreach ($this->input('items', []) as $index => $item) {
                    $itemId = (int) ($item['sales_invoice_item_id'] ?? 0);
                    $quantity = (int) ($item['quantity'] ?? 0);

                    if (! in_array($itemId, $invoiceItemIds, true)) {
                        $validator->errors()->add(
                            "items.$index.sales_invoice_item_id",
                            'Each return line must belong to the selected sales invoice.',
                        );

                        continue;
                    }

                    if ($quantity < 1) {
                        continue;
                    }

                    $hasReturnQuantity = true;
                    $requestedByItem[$itemId] = ($requestedByItem[$itemId] ?? 0) + $quantity;
                    $available = $remaining[$itemId] ?? 0;

                    if ($requestedByItem[$itemId] > $available) {
                        $validator->errors()->add(
                            "items.$index.quantity",
                            "Return quantity cannot exceed the remaining sold quantity ({$available}).",
                        );
                    }
                }

                if (! $hasReturnQuantity) {
                    $validator->errors()->add('items', 'Enter a return quantity for at least one item.');
                }
            },
        ];
    }

    /**
     * @return array{
     *     sales_invoice_id: int,
     *     note_date: string,
     *     reason: string,
     *     items: list<array{sales_invoice_item_id: int, quantity: int}>
     * }
     */
    public function noteAttributes(): array
    {
        $validated = $this->validated();

        return [
            'sales_invoice_id' => (int) $validated['sales_invoice_id'],
            'note_date' => $validated['note_date'],
            'reason' => $validated['reason'],
            'items' => collect($validated['items'])
                ->filter(fn (array $item): bool => (int) $item['quantity'] > 0)
                ->map(fn (array $item): array => [
                    'sales_invoice_item_id' => (int) $item['sales_invoice_item_id'],
                    'quantity' => (int) $item['quantity'],
                ])
                ->values()
                ->all(),
        ];
    }
}
