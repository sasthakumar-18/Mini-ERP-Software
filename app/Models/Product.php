<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'unit_price_paise',
    'tax_percent',
    'stock_on_hand',
    'reorder_level',
    'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use Auditable, BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit_price_paise' => 'integer',
            'tax_percent' => 'decimal:2',
            'stock_on_hand' => 'integer',
            'reorder_level' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function salesInvoiceItems(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class);
    }

    public function purchaseInvoiceItems(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class);
    }

    public function creditNoteItems(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }

    public function debitNoteItems(): HasMany
    {
        return $this->hasMany(DebitNoteItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function isLowStock(?int $threshold = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $threshold ??= (int) config('inventory.low_stock_threshold');

        if ($this->reorder_level !== null) {
            return $this->stock_on_hand <= $this->reorder_level;
        }

        return $this->stock_on_hand <= $threshold;
    }

    /**
     * A product is low stock when it is active and stock_on_hand is at or below
     * its reorder_level, or the given threshold when reorder_level is null.
     */
    #[Scope]
    protected function lowStock(Builder $query, int $threshold): void
    {
        $query->where('is_active', true)
            ->where(function (Builder $query) use ($threshold): void {
                $query->where(function (Builder $query): void {
                    $query->whereNotNull('reorder_level')
                        ->whereColumn('stock_on_hand', '<=', 'reorder_level');
                })->orWhere(function (Builder $query) use ($threshold): void {
                    $query->whereNull('reorder_level')
                        ->where('stock_on_hand', '<=', $threshold);
                });
            });
    }
}
