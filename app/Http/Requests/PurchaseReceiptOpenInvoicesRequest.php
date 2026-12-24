<?php

namespace App\Http\Requests;

use App\Models\PurchaseReceipt;
use Illuminate\Foundation\Http\FormRequest;

class PurchaseReceiptOpenInvoicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PurchaseReceipt::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
