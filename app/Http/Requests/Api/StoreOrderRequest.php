<?php

namespace App\Http\Requests\Api;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Product;
use App\Services\CurrentCompany;
use App\Support\CompanyAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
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
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_name' => ['required', 'string', 'max:150'],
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
            'payment_status' => ['sometimes', Rule::in([PaymentStatus::Paid->value, PaymentStatus::Unpaid->value])],
            'payment_method' => ['sometimes', 'nullable', Rule::enum(PaymentMethod::class)],
            'amount_received' => ['required_unless:payment_status,'.PaymentStatus::Unpaid->value, 'integer', 'min:0'],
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

    public function idempotencyKey(): ?string
    {
        $key = $this->header('Idempotency-Key');

        if (! is_string($key)) {
            return null;
        }

        $key = trim($key);

        return $key === '' ? null : $key;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (): void {
                $this->abortIfProductsBelongToAnotherCompany();
            },
            function ($validator): void {
                $key = $this->idempotencyKey();

                if ($key !== null && strlen($key) > 100) {
                    $validator->errors()->add('idempotency_key', 'The Idempotency-Key header may not be greater than 100 characters.');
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

    private function abortIfProductsBelongToAnotherCompany(): void
    {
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
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('payment_status') === PaymentStatus::Unpaid->value && ! $this->filled('amount_received')) {
            $this->merge(['amount_received' => 0]);
        }
    }

    /**
     * @return array{customer_email: string, customer_name: string, items: list<array{product_id: int, quantity: int, unit_price_paise?: int|null}>, amount_received: int, payment_status?: string, payment_method?: string|null}
     */
    public function validatedPayload(): array
    {
        $payload = $this->safe()->only([
            'customer_email',
            'customer_name',
            'items',
            'amount_received',
            'payment_status',
            'payment_method',
        ]);

        $payload['payment_status'] = $payload['payment_status'] ?? PaymentStatus::Paid->value;
        $payload['amount_received'] = (int) ($payload['amount_received'] ?? 0);

        return $payload;
    }
}
