<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\SalesInvoiceItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'sales_invoice_id',
    'product_id',
    'product_code',
    'product_name',
    'quantity',
    'unit_price_paise',
    'tax_percent',
    'line_subtotal_paise',
    'line_tax_paise',
    'line_total_paise',
])]
class SalesInvoiceItem extends Model
{
    /** @use HasFactory<SalesInvoiceItemFactory> */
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

    public function salesInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function creditNoteItems(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }
}
