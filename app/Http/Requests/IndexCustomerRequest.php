<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Support\ListTable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexCustomerRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const SORT_COLUMNS = [
        'name',
        'email',
        'phone',
    ];

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', Customer::class) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:150'],
            'has_phone' => ['nullable', 'string', Rule::in(['yes', 'no'])],
            'sort' => ['nullable', 'string', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', Rule::in(ListTable::PER_PAGE_OPTIONS)],
        ];
    }

    /**
     * @return array{q: string, has_phone: string|null, sort: string, direction: string, per_page: int}
     */
    public function listFilters(): array
    {
        $validated = $this->validated();

        return [
            'q' => $validated['q'] ?? '',
            'has_phone' => $validated['has_phone'] ?? null,
            'sort' => ListTable::sort($validated['sort'] ?? null, self::SORT_COLUMNS, 'name'),
            'direction' => ListTable::direction($validated['direction'] ?? null, 'asc'),
            'per_page' => ListTable::perPage($validated['per_page'] ?? ListTable::DEFAULT_PER_PAGE),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'q' => $this->filled('q') ? trim($this->string('q')->toString()) : null,
            'has_phone' => $this->filled('has_phone') ? $this->input('has_phone') : null,
            'sort' => $this->filled('sort') ? $this->string('sort')->toString() : null,
            'direction' => $this->filled('direction') ? $this->string('direction')->toString() : null,
            'per_page' => $this->filled('per_page') ? $this->integer('per_page') : null,
        ]);
    }
}
