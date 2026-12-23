<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\CreditNoteItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'credit_note_id',
    'sales_invoice_item_id',
    'product_id',
    'quantity',
    'unit_price_paise',
    'tax_percent',
    'line_subtotal_paise',
    'line_tax_paise',
    'line_total_paise',
])]
class CreditNoteItem extends Model
{
    /** @use HasFactory<CreditNoteItemFactory> */
    use BelongsToCompany, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_price_paise' => 'integer',
            'tax_percent' => 'decimal:2',
            'line_subtotal_paise' => 'integer',
            'line_tax_paise' => 'integer',
            'line_total_paise' => 'integer',
        ];
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    public function salesInvoiceItem(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
