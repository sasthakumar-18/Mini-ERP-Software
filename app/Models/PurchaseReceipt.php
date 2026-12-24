<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\PurchaseReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'receipt_number',
    'vendor_id',
    'receipt_date',
    'method',
    'reference',
    'amount_paise',
    'allocated_paise',
    'unallocated_paise',
    'status',
    'notes',
    'cancelled_at',
    'cancel_reason',
])]
class PurchaseReceipt extends Model
{
    /** @use HasFactory<PurchaseReceiptFactory> */
    use Auditable, BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'method' => PaymentMethod::class,
            'amount_paise' => 'integer',
            'allocated_paise' => 'integer',
            'unallocated_paise' => 'integer',
            'status' => ReceiptStatus::class,
            'cancelled_at' => 'datetime',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'receipt');
    }
}
