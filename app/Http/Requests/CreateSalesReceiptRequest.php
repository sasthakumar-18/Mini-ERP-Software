<?php

namespace App\Http\Requests;

use App\Models\SalesReceipt;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateSalesReceiptRequest extends FormRequest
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
            'customer_id' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'customer_id' => $this->filled('customer_id') ? $this->input('customer_id') : null,
            'invoice_id' => $this->filled('invoice_id') ? $this->input('invoice_id') : null,
        ]);
    }
}
