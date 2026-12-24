<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'payable_type',
    'payable_id',
    'receipt_type',
    'receipt_id',
    'amount_paise',
    'method',
    'reference',
    'paid_at',
    'reversed_at',
])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    public function auditsUpdatedBy(): bool
    {
        return false;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_paise' => 'integer',
            'method' => PaymentMethod::class,
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function receipt(): MorphTo
    {
        return $this->morphTo();
    }
}
