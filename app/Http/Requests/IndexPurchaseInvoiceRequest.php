<?php

namespace App\Http\Requests;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Models\PurchaseInvoice;
use App\Services\CurrentCompany;
use App\Support\DateRangePreset;
use App\Support\ListTable;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IndexPurchaseInvoiceRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const SORT_COLUMNS = [
        'invoice_date',
        'invoice_number',
        'vendor_bill_number',
        'vendor_name',
        'status',
        'grand_total',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', PurchaseInvoice::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'range' => ['nullable', 'string', Rule::in(DateRangePreset::optionalValues())],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'status' => ['nullable', Rule::enum(DocumentStatus::class)],
            'payment_status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'vendor_id' => [
                'nullable',
                'integer',
                Rule::exists('vendors', 'id')->where(
                    fn ($query) => $query->where('company_id', app(CurrentCompany::class)->requireId())
                ),
            ],
            'min_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'max_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'sort' => ['nullable', 'string', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(ListTable::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min_amount.regex' => 'The minimum amount must be a rupee value with up to 2 decimal places.',
            'max_amount.regex' => 'The maximum amount must be a rupee value with up to 2 decimal places.',
            'sort.in' => 'Sort by a column from this table.',
            'direction.in' => 'Sort direction must be ascending or descending.',
            'per_page.in' => 'Choose 10, 25, 50, or 100 rows per page.',
        ];
    }

    /**
     * @return array{
     *     q: string,
     *     range: string,
     *     from_date: string|null,
     *     to_date: string|null,
     *     status: string|null,
     *     payment_status: string|null,
     *     vendor_id: int|null,
     *     min_amount: string|null,
     *     max_amount: string|null,
     *     min_amount_paise: int|null,
     *     max_amount_paise: int|null,
     *     sort: string,
     *     direction: string,
     *     per_page: int
     * }
     */
    public function listFilters(): array
    {
        $validated = $this->validated();
        $dates = DateRangePreset::resolveOptional(
            $validated['range'] ?? null,
            $validated['from_date'] ?? null,
            $validated['to_date'] ?? null,
        );
        $minAmount = $validated['min_amount'] ?? null;
        $maxAmount = $validated['max_amount'] ?? null;

        return [
            'q' => $validated['q'] ?? '',
            'range' => $dates['range'],
            'from_date' => $dates['from_date'],
            'to_date' => $dates['to_date'],
            'status' => $validated['status'] ?? null,
            'payment_status' => $validated['payment_status'] ?? null,
            'vendor_id' => isset($validated['vendor_id']) ? (int) $validated['vendor_id'] : null,
            'min_amount' => $minAmount,
            'max_amount' => $maxAmount,
            'min_amount_paise' => is_string($minAmount) ? Money::rupeesToPaise($minAmount) : null,
            'max_amount_paise' => is_string($maxAmount) ? Money::rupeesToPaise($maxAmount) : null,
            'sort' => ListTable::sort($validated['sort'] ?? null, self::SORT_COLUMNS, 'invoice_date'),
            'direction' => ListTable::direction($validated['direction'] ?? null, 'desc'),
            'per_page' => ListTable::perPage($validated['per_page'] ?? ListTable::DEFAULT_PER_PAGE),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'range' => $this->filled('range') ? $this->string('range')->toString() : null,
            'from_date' => $this->filled('from_date') ? $this->input('from_date') : null,
            'to_date' => $this->filled('to_date') ? $this->input('to_date') : null,
            'status' => $this->filled('status') ? $this->input('status') : null,
            'payment_status' => $this->filled('payment_status') ? $this->input('payment_status') : null,
            'vendor_id' => $this->filled('vendor_id') ? $this->input('vendor_id') : null,
            'min_amount' => $this->filled('min_amount') ? trim($this->string('min_amount')->toString()) : null,
            'max_amount' => $this->filled('max_amount') ? trim($this->string('max_amount')->toString()) : null,
            'sort' => $this->filled('sort') ? $this->string('sort')->toString() : null,
            'direction' => $this->filled('direction') ? $this->string('direction')->toString() : null,
            'per_page' => $this->filled('per_page') ? $this->integer('per_page') : null,
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $min = $this->input('min_amount');
            $max = $this->input('max_amount');

            if (! is_string($min) || ! is_string($max)) {
                return;
            }

            $minPaise = Money::rupeesToPaise($min);
            $maxPaise = Money::rupeesToPaise($max);

            if ($minPaise !== null && $maxPaise !== null && $maxPaise < $minPaise) {
                $validator->errors()->add('max_amount', 'The maximum amount must be greater than or equal to the minimum amount.');
            }
        });
    }
}
