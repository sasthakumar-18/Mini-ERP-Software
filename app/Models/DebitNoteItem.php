<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\DebitNoteItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'debit_note_id',
    'purchase_invoice_item_id',
    'product_id',
    'quantity',
    'unit_cost_paise',
    'tax_percent',
    'line_subtotal_paise',
    'line_tax_paise',
    'line_total_paise',
])]
class DebitNoteItem extends Model
{
    /** @use HasFactory<DebitNoteItemFactory> */
    use BelongsToCompany, HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_cost_paise' => 'integer',
            'tax_percent' => 'decimal:2',
            'line_subtotal_paise' => 'integer',
            'line_tax_paise' => 'integer',
            'line_total_paise' => 'integer',
        ];
    }

    public function debitNote(): BelongsTo
    {
        return $this->belongsTo(DebitNote::class);
    }

    public function purchaseInvoiceItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoiceItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
