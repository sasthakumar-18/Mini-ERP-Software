<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesInvoiceItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product_code' => $this->product_code,
            'product_name' => $this->product_name,
            'quantity' => $this->quantity,
            'unit_price_paise' => $this->unit_price_paise,
            'tax_percent' => $this->tax_percent,
            'line_subtotal_paise' => $this->line_subtotal_paise,
            'line_tax_paise' => $this->line_tax_paise,
            'line_total_paise' => $this->line_total_paise,
        ];
    }
}
