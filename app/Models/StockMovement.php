<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'product_id',
    'type',
    'quantity_change',
    'stock_after',
    'reference_type',
    'reference_id',
    'reason',
])]
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    public function auditsUpdatedBy(): bool
    {
        return false;
    }

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity_change' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function sourceLabel(): ?string
    {
        $reference = $this->reference;

        if ($reference === null) {
            return null;
        }

        return match (true) {
            $reference instanceof SalesInvoice, $reference instanceof PurchaseInvoice => $reference->invoice_number,
            $reference instanceof CreditNote, $reference instanceof DebitNote => $reference->note_number,
            default => class_basename($reference).' #'.$reference->getKey(),
        };
    }

    public function sourceUrl(): ?string
    {
        $reference = $this->reference;

        if ($reference === null) {
            return null;
        }

        if (in_array(SoftDeletes::class, class_uses_recursive($reference), true) && $reference->trashed()) {
            return null;
        }

        return match (true) {
            $reference instanceof SalesInvoice => route('sales.invoices.show', $reference),
            $reference instanceof PurchaseInvoice => route('purchases.invoices.show', $reference),
            $reference instanceof CreditNote => route('sales.credit-notes.show', $reference),
            $reference instanceof DebitNote => route('purchases.debit-notes.show', $reference),
            default => null,
        };
    }
}
