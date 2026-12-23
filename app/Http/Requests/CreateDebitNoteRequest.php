<?php

namespace App\Http\Requests;

use App\Models\DebitNote;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateDebitNoteRequest extends FormRequest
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
                'nullable',
                'integer',
                Rule::exists('purchase_invoices', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $invoiceId = $this->filled('purchase_invoice_id')
            ? $this->input('purchase_invoice_id')
            : $this->old('purchase_invoice_id');

        $this->merge([
            'purchase_invoice_id' => filled($invoiceId) ? $invoiceId : null,
        ]);
    }
}
