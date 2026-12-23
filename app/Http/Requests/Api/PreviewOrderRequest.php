<?php

namespace App\Http\Requests\Api;

use App\Models\Product;
use App\Services\CurrentCompany;
use App\Support\CompanyAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PreviewOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where(fn ($query) => $query
                    ->where('company_id', app(CurrentCompany::class)->requireId())
                    ->where('is_active', true)
                    ->whereNull('deleted_at')),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price_paise' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'amount_received' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.product_id.exists' => 'The selected product is invalid or inactive.',
            'items.*.unit_price_paise.integer' => 'Rate must be an integer number of paise.',
            'amount_received.integer' => 'Amount received must be an integer number of paise.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (): void {
                $productIds = collect($this->input('items', []))
                    ->pluck('product_id')
                    ->filter(fn (mixed $id): bool => is_numeric($id))
                    ->map(fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->values()
                    ->all();

                if ($productIds === []) {
                    return;
                }

                $belongsToAnotherCompany = Product::withoutCompanyScope(function () use ($productIds): bool {
                    return Product::query()
                        ->whereIn('id', $productIds)
                        ->where('company_id', '!=', app(CurrentCompany::class)->requireId())
                        ->exists();
                });

                if ($belongsToAnotherCompany) {
                    abort(404);
                }
            },
            function ($validator): void {
                $this->rejectUnauthorizedRateOverrides($validator);
            },
        ];
    }

    private function rejectUnauthorizedRateOverrides(Validator $validator): void
    {
        if (app(CompanyAccess::class)->canManageOperations()) {
            return;
        }

        $items = $this->input('items', []);

        if (! is_array($items)) {
            return;
        }

        $productIds = collect($items)
            ->pluck('product_id')
            ->filter(fn (mixed $id): bool => is_numeric($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        foreach ($items as $index => $item) {
            if (! is_array($item) || ! array_key_exists('unit_price_paise', $item) || $item['unit_price_paise'] === null) {
                continue;
            }

            $product = $products->get((int) ($item['product_id'] ?? 0));

            if ($product !== null && (int) $item['unit_price_paise'] !== (int) $product->unit_price_paise) {
                $validator->errors()->add(
                    "items.$index.unit_price_paise",
                    'Only managers can change the rate.',
                );
            }
        }
    }
}
