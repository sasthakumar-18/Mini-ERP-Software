<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Purchase = 'purchase';
    case Sale = 'sale';
    case CreditNote = 'credit_note';
    case DebitNote = 'debit_note';
    case Adjustment = 'adjustment';
    case Reversal = 'reversal';
}
