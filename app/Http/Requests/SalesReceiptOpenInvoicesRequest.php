<?php

namespace App\Http\Requests;

use App\Models\SalesReceipt;
use Illuminate\Foundation\Http\FormRequest;

class SalesReceiptOpenInvoicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SalesReceipt::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
