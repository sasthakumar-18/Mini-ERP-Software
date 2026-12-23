<?php

namespace App\Http\Requests;

use App\Models\Vendor;
use App\Support\ListTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexVendorRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const SORT_COLUMNS = [
        'name',
        'email',
        'phone',
        'gstin',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Vendor::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'has_gstin' => ['nullable', 'string', Rule::in(['yes', 'no'])],
            'sort' => ['nullable', 'string', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(ListTable::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * @return array{q: string, has_gstin: string|null, sort: string, direction: string, per_page: int}
     */
    public function listFilters(): array
    {
        $validated = $this->validated();

        return [
            'q' => $validated['q'] ?? '',
            'has_gstin' => $validated['has_gstin'] ?? null,
            'sort' => ListTable::sort($validated['sort'] ?? null, self::SORT_COLUMNS, 'name'),
            'direction' => ListTable::direction($validated['direction'] ?? null, 'asc'),
            'per_page' => ListTable::perPage($validated['per_page'] ?? ListTable::DEFAULT_PER_PAGE),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'has_gstin' => $this->filled('has_gstin') ? $this->input('has_gstin') : null,
            'sort' => $this->filled('sort') ? $this->string('sort')->toString() : null,
            'direction' => $this->filled('direction') ? $this->string('direction')->toString() : null,
            'per_page' => $this->filled('per_page') ? $this->integer('per_page') : null,
        ]);
    }
}
