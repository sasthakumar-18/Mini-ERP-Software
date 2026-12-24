<?php

namespace App\Enums;

enum ReceiptStatus: string
{
    case Posted = 'posted';
    case Cancelled = 'cancelled';
}
