<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Models\PurchaseInvoice;
use Illuminate\Validation\Rule;

class UpdatePurchaseInvoiceRequest extends StorePurchaseInvoiceRequest
{
    public function authorize(): bool
    {
        $invoice = $this->route('purchaseInvoice');

        return $invoice instanceof PurchaseInvoice
            && $invoice->status === DocumentStatus::Draft;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        /** @var PurchaseInvoice $invoice */
        $invoice = $this->route('purchaseInvoice');

        $rules['vendor_bill_number'] = [
            'nullable',
            'string',
            'max:50',
            Rule::unique('purchase_invoices', 'vendor_bill_number')
                ->where(fn ($query) => $query->where('vendor_id', $this->integer('vendor_id')))
                ->ignore($invoice->id),
        ];

        return $rules;
    }
}
