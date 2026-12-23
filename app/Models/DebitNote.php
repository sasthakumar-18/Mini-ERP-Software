<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use Database\Factories\DebitNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'note_number',
    'purchase_invoice_id',
    'vendor_id',
    'status',
    'note_date',
    'reason',
    'subtotal_paise',
    'tax_paise',
    'round_off_paise',
    'total_paise',
    'created_by',
    'posted_at',
    'cancelled_at',
    'cancel_reason',
])]
class DebitNote extends Model
{
    /** @use HasFactory<DebitNoteFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'note_date' => 'date',
            'subtotal_paise' => 'integer',
            'tax_paise' => 'integer',
            'round_off_paise' => 'integer',
            'total_paise' => 'integer',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function purchaseInvoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DebitNoteItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
