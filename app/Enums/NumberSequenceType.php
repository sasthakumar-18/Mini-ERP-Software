<?php

namespace App\Enums;

enum NumberSequenceType: string
{
    case SalesInvoice = 'sales_invoice';
    case PurchaseInvoice = 'purchase_invoice';
    case CreditNote = 'credit_note';
    case DebitNote = 'debit_note';
    case SalesReceipt = 'sales_receipt';
    case PurchaseReceipt = 'purchase_receipt';
}
