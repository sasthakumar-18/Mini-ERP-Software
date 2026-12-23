<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'unit_price_paise' => $this->unit_price_paise,
            'tax_percent' => $this->tax_percent,
            'stock_on_hand' => $this->stock_on_hand,
            'reorder_level' => $this->reorder_level,
            'is_active' => $this->is_active,
        ];
    }
}
