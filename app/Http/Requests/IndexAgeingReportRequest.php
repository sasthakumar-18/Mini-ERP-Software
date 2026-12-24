<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAgeingReportRequest extends FormRequest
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
            'side' => ['nullable', 'string', Rule::in(['receivable', 'payable'])],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')],
            'vendor_id' => ['nullable', 'integer', Rule::exists('vendors', 'id')],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'side' => $this->filled('side') ? $this->input('side') : 'receivable',
            'customer_id' => $this->filled('customer_id') ? $this->input('customer_id') : null,
            'vendor_id' => $this->filled('vendor_id') ? $this->input('vendor_id') : null,
        ]);
    }
}
