<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Support\ListTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexProductRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const SORT_COLUMNS = [
        'code',
        'name',
        'unit_price',
        'stock_on_hand',
        'status',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Product::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::in(['active', 'inactive'])],
            'low_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'string', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(ListTable::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * @return array{q: string, status: string|null, low_stock: bool, sort: string, direction: string, per_page: int}
     */
    public function listFilters(): array
    {
        $validated = $this->validated();

        return [
            'q' => $validated['q'] ?? '',
            'status' => $validated['status'] ?? null,
            'low_stock' => (bool) ($validated['low_stock'] ?? false),
            'sort' => ListTable::sort($validated['sort'] ?? null, self::SORT_COLUMNS, 'name'),
            'direction' => ListTable::direction($validated['direction'] ?? null, 'asc'),
            'per_page' => ListTable::perPage($validated['per_page'] ?? ListTable::DEFAULT_PER_PAGE),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'status' => $this->filled('status') ? $this->input('status') : null,
            'low_stock' => $this->boolean('low_stock'),
            'sort' => $this->filled('sort') ? $this->string('sort')->toString() : null,
            'direction' => $this->filled('direction') ? $this->string('direction')->toString() : null,
            'per_page' => $this->filled('per_page') ? $this->integer('per_page') : null,
        ]);
    }
}
