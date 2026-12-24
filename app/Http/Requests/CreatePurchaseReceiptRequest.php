<?php

namespace App\Http\Requests;

use App\Models\PurchaseReceipt;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreatePurchaseReceiptRequest extends FormRequest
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
            'vendor_id' => ['nullable', 'integer'],
            'invoice_id' => ['nullable', 'integer'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'vendor_id' => $this->filled('vendor_id') ? $this->input('vendor_id') : null,
            'invoice_id' => $this->filled('invoice_id') ? $this->input('invoice_id') : null,
        ]);
    }
}
