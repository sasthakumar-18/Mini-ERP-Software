<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sales_invoice_id' => [
                'nullable',
                'integer',
                Rule::exists('sales_invoices', 'id')->whereNull('deleted_at'),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $invoiceId = $this->filled('sales_invoice_id')
            ? $this->input('sales_invoice_id')
            : $this->old('sales_invoice_id');

        $this->merge([
            'sales_invoice_id' => filled($invoiceId) ? $invoiceId : null,
        ]);
    }
}
