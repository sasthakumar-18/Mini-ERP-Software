<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LowStockProductRequest extends FormRequest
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
            'threshold' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    public function threshold(): int
    {
        if ($this->filled('threshold')) {
            return $this->integer('threshold');
        }

        return (int) config('inventory.low_stock_threshold');
    }
}
