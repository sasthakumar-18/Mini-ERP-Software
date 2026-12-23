<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Models\DebitNote;
use App\Models\PurchaseInvoice;
use App\Services\DebitNoteService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDebitNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', DebitNote::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'purchase_invoice_id' => [
                'required',
                'integer',
                Rule::exists('purchase_invoices', 'id')->whereNull('deleted_at'),
            ],
            'note_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_invoice_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(DebitNoteService $notes): array
    {
        return [
            function (Validator $validator) use ($notes): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $invoice = PurchaseInvoice::query()
                    ->with('items')
                    ->find($this->integer('purchase_invoice_id'));

                if ($invoice === null || $invoice->status !== DocumentStatus::Posted) {
                    $validator->errors()->add(
                        'purchase_invoice_id',
                        'Debit notes can only be created against a posted purchase invoice.',
                    );

                    return;
                }

                $remaining = $notes->remainingQuantities($invoice);
                $invoiceItemIds = $invoice->items->pluck('id')->all();
                $hasReturnQuantity = false;
                $requestedByItem = [];

                foreach ($this->input('items', []) as $index => $item) {
                    $itemId = (int) ($item['purchase_invoice_item_id'] ?? 0);
                    $quantity = (int) ($item['quantity'] ?? 0);

                    if (! in_array($itemId, $invoiceItemIds, true)) {
                        $validator->errors()->add(
                            "items.$index.purchase_invoice_item_id",
                            'Each return line must belong to the selected purchase invoice.',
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
                            "Return quantity cannot exceed the remaining purchased quantity ({$available}).",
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
     *     purchase_invoice_id: int,
     *     note_date: string,
     *     reason: string,
     *     items: list<array{purchase_invoice_item_id: int, quantity: int}>
     * }
     */
    public function noteAttributes(): array
    {
        $validated = $this->validated();

        return [
            'purchase_invoice_id' => (int) $validated['purchase_invoice_id'],
            'note_date' => $validated['note_date'],
            'reason' => $validated['reason'],
            'items' => collect($validated['items'])
                ->filter(fn (array $item): bool => (int) $item['quantity'] > 0)
                ->map(fn (array $item): array => [
                    'purchase_invoice_item_id' => (int) $item['purchase_invoice_item_id'],
                    'quantity' => (int) $item['quantity'],
                ])
                ->values()
                ->all(),
        ];
    }
}
