<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexPurchaseReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewReports') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
            'status' => ['nullable', Rule::enum(DocumentStatus::class)],
            'payment_status' => ['nullable', Rule::enum(PaymentStatus::class)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'from_date' => $this->filled('from_date') ? $this->input('from_date') : null,
            'to_date' => $this->filled('to_date') ? $this->input('to_date') : null,
            'vendor_id' => $this->filled('vendor_id') ? $this->input('vendor_id') : null,
            'status' => $this->exists('status')
                ? ($this->filled('status') ? $this->input('status') : null)
                : DocumentStatus::Posted->value,
            'payment_status' => $this->filled('payment_status') ? $this->input('payment_status') : null,
        ]);
    }
}
