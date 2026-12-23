<?php

namespace App\Models;

use App\Enums\NumberSequenceType;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\NumberSequenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'year', 'last_number'])]
class NumberSequence extends Model
{
    /** @use HasFactory<NumberSequenceFactory> */
    use BelongsToCompany, HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => NumberSequenceType::class,
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
