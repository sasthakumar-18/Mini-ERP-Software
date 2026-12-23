<?php

namespace App\Http\Requests;

use App\Models\PurchaseInvoice;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CancelPurchaseInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('purchaseInvoice');

        return $invoice instanceof PurchaseInvoice
            && ($this->user()?->can('cancel', $invoice) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cancel_reason' => ['required', 'string', 'max:255'],
        ];
    }
}
