<?php

namespace App\Http\Requests;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Services\CurrentCompany;
use App\Support\DateRangePreset;
use App\Support\ListTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexStockLedgerRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const SORT_COLUMNS = [
        'created_at',
        'product_name',
        'type',
        'quantity_change',
        'stock_after',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('viewLedger', Product::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'product_id' => [
                'nullable',
                'integer',
                Rule::exists('products', 'id')->where(
                    fn ($query) => $query->where('company_id', app(CurrentCompany::class)->requireId())
                ),
            ],
            'range' => ['nullable', 'string', Rule::in(DateRangePreset::optionalValues())],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'type' => ['nullable', Rule::enum(StockMovementType::class)],
            'sort' => ['nullable', 'string', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(ListTable::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * @return array{
     *     q: string,
     *     product_id: int|null,
     *     range: string,
     *     from_date: string|null,
     *     to_date: string|null,
     *     type: string|null,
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

        return [
            'q' => $validated['q'] ?? '',
            'product_id' => isset($validated['product_id']) ? (int) $validated['product_id'] : null,
            'range' => $dates['range'],
            'from_date' => $dates['from_date'],
            'to_date' => $dates['to_date'],
            'type' => $validated['type'] ?? null,
            'sort' => ListTable::sort($validated['sort'] ?? null, self::SORT_COLUMNS, 'created_at'),
            'direction' => ListTable::direction($validated['direction'] ?? null, 'desc'),
            'per_page' => ListTable::perPage($validated['per_page'] ?? ListTable::DEFAULT_PER_PAGE),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'product_id' => $this->filled('product_id') ? $this->input('product_id') : null,
            'range' => $this->filled('range') ? $this->string('range')->toString() : null,
            'from_date' => $this->filled('from_date') ? $this->input('from_date') : null,
            'to_date' => $this->filled('to_date') ? $this->input('to_date') : null,
            'type' => $this->filled('type') ? $this->input('type') : null,
            'sort' => $this->filled('sort') ? $this->string('sort')->toString() : null,
            'direction' => $this->filled('direction') ? $this->string('direction')->toString() : null,
            'per_page' => $this->filled('per_page') ? $this->integer('per_page') : null,
        ]);
    }
}
