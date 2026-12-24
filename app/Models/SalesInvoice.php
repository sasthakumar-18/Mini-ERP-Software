<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\SalesInvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'invoice_number',
    'customer_id',
    'status',
    'invoice_date',
    'subtotal_paise',
    'tax_paise',
    'round_off_paise',
    'grand_total_paise',
    'amount_received_paise',
    'balance_returned_paise',
    'paid_paise',
    'credited_paise',
    'due_date',
    'payment_status',
    'idempotency_key',
    'notes',
    'posted_at',
    'cancelled_at',
    'cancel_reason',
])]
class SalesInvoice extends Model
{
    /** @use HasFactory<SalesInvoiceFactory> */
    use Auditable, BelongsToCompany, HasFactory, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'paid_paise' => 0,
        'credited_paise' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'invoice_date' => 'date',
            'due_date' => 'date',
            'subtotal_paise' => 'integer',
            'tax_paise' => 'integer',
            'round_off_paise' => 'integer',
            'grand_total_paise' => 'integer',
            'amount_received_paise' => 'integer',
            'balance_returned_paise' => 'integer',
            'paid_paise' => 'integer',
            'credited_paise' => 'integer',
            'payment_status' => PaymentStatus::class,
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return Attribute<int, never>
     */
    protected function balancePaise(): Attribute
    {
        return Attribute::get(fn (): int => max(
            0,
            (int) $this->grand_total_paise - (int) $this->credited_paise - (int) $this->paid_paise,
        ));
    }

    /**
     * Compare settled amounts with addition so MySQL unsigned money columns
     * cannot underflow when paid plus credited exceeds the grand total.
     */
    #[Scope]
    protected function outstanding(Builder $query): void
    {
        $query->whereRaw('grand_total_paise > credited_paise + paid_paise');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SalesInvoiceItem::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    public function canBeEdited(): bool
    {
        return $this->editBlockedReason() === null;
    }

    public function editBlockedReason(): ?string
    {
        if ($this->status === DocumentStatus::Cancelled) {
            return 'Cancelled invoices cannot be edited.';
        }

        if ($this->payment_status === PaymentStatus::Paid) {
            return 'Paid invoices cannot be edited.';
        }

        if ($this->payment_status === PaymentStatus::Partial) {
            return 'Partial invoices cannot be edited.';
        }

        return null;
    }
}
