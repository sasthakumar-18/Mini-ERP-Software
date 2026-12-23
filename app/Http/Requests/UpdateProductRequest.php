<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Services\CurrentCompany;
use App\Support\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product
            && ($this->user()?->can('update', $product) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('products', 'code')
                ->where(fn (Builder $query) => $query->where('company_id', app(CurrentCompany::class)->requireId()))
                ->ignore($product->id)],
            'name' => ['required', 'string', 'max:150'],
            'unit_price' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'tax_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'unit_price.regex' => 'Enter the unit price in rupees, with up to two decimal places.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'reorder_level' => $this->filled('reorder_level') ? $this->input('reorder_level') : null,
        ]);
    }

    /**
     * @return array{code: string, name: string, unit_price_paise: int, tax_percent: string, reorder_level: int|null, is_active: bool}
     */
    public function productAttributes(): array
    {
        $validated = $this->validated();

        return [
            'code' => $validated['code'],
            'name' => $validated['name'],
            'unit_price_paise' => Money::rupeesToPaise($validated['unit_price']),
            'tax_percent' => $validated['tax_percent'],
            'reorder_level' => $validated['reorder_level'] ?? null,
            'is_active' => (bool) $validated['is_active'],
        ];
    }
}
