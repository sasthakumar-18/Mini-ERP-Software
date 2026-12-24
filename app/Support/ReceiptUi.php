<?php

namespace App\Support;

use App\Models\PurchaseReceipt;
use App\Models\SalesReceipt;

class ReceiptUi
{
    /**
     * @return array<string, mixed>
     */
    public static function sales(): array
    {
        return [
            'side' => 'sales',
            'title' => 'Sales receipts',
            'createTitle' => 'New Sales Receipt',
            'printHeading' => 'Sales receipt',
            'pdfHeading' => 'Sales Receipt',
            'partyLabel' => 'Customer',
            'partyRelation' => 'customer',
            'partyIdField' => 'customer_id',
            'searchPlaceholder' => 'Receipt, reference, or customer',
            'partySearchPlaceholder' => 'Search customer',
            'selectPartyMessage' => 'Select a customer to load unpaid invoices.',
            'noMatchingParty' => 'No matching customers.',
            'noUnpaidInvoices' => 'This customer has no unpaid invoices.',
            'balanceCardTitle' => 'Customer balance',
            'settledColumn' => 'Paid and Credited',
            'amountField' => 'amount_received',
            'amountLabel' => 'Amount Received',
            'amountFooterLabel' => 'Amount Received',
            'amountTotalsLabel' => 'Amount received',
            'createButton' => 'New sales receipt',
            'indexRoute' => 'sales.receipts.index',
            'createRoute' => 'sales.receipts.create',
            'storeRoute' => 'sales.receipts.store',
            'showRoute' => 'sales.receipts.show',
            'printRoute' => 'sales.receipts.print',
            'pdfRoute' => 'sales.receipts.pdf',
            'cancelRoute' => 'sales.receipts.cancel',
            'allocateRoute' => 'sales.receipts.allocate',
            'allocateStoreRoute' => 'sales.receipts.allocate.store',
            'invoiceShowRoute' => 'sales.invoices.show',
            'openInvoicesBase' => '/sales/receipts/customers',
            'emptyListTitle' => 'No sales receipts found',
            'emptyListMessage' => 'No sales receipts match the current date range or filters.',
            'partySortKey' => 'customer_name',
            'backToList' => 'Back to sales receipts',
            'backToReceipt' => 'Back to sales receipt',
            'modelClass' => SalesReceipt::class,
            'loadedAllocateMessage' => 'Allocate the amount received against unpaid invoices. Any remainder is kept as advance.',
            'emptyCreateInvoicesMessage' => 'This customer has no unpaid invoices. The full amount will be kept as advance.',
            'loadedAdvanceMessage' => 'Allocate the unallocated advance against this customer\'s unpaid invoices.',
            'overflowCreateMessage' => 'Allocated amount cannot exceed the amount received.',
            'selectPartyError' => 'Select a customer.',
            'amountError' => 'Enter the amount received in rupees, with up to two decimal places.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function purchases(): array
    {
        return [
            'side' => 'purchases',
            'title' => 'Purchase receipts',
            'createTitle' => 'New Purchase Receipt',
            'printHeading' => 'Purchase receipt',
            'pdfHeading' => 'Purchase Receipt',
            'partyLabel' => 'Vendor',
            'partyRelation' => 'vendor',
            'partyIdField' => 'vendor_id',
            'searchPlaceholder' => 'Receipt, reference, or vendor',
            'partySearchPlaceholder' => 'Search vendor',
            'selectPartyMessage' => 'Select a vendor to load unpaid invoices.',
            'noMatchingParty' => 'No matching vendors.',
            'noUnpaidInvoices' => 'This vendor has no unpaid invoices.',
            'balanceCardTitle' => 'Vendor outstanding',
            'settledColumn' => 'Paid and Debited',
            'amountField' => 'amount_paid',
            'amountLabel' => 'Amount Paid',
            'amountFooterLabel' => 'Amount Paid',
            'amountTotalsLabel' => 'Amount paid',
            'createButton' => 'New purchase receipt',
            'indexRoute' => 'purchases.receipts.index',
            'createRoute' => 'purchases.receipts.create',
            'storeRoute' => 'purchases.receipts.store',
            'showRoute' => 'purchases.receipts.show',
            'printRoute' => 'purchases.receipts.print',
            'pdfRoute' => 'purchases.receipts.pdf',
            'cancelRoute' => 'purchases.receipts.cancel',
            'allocateRoute' => 'purchases.receipts.allocate',
            'allocateStoreRoute' => 'purchases.receipts.allocate.store',
            'invoiceShowRoute' => 'purchases.invoices.show',
            'openInvoicesBase' => '/purchases/receipts/vendors',
            'emptyListTitle' => 'No purchase receipts found',
            'emptyListMessage' => 'No purchase receipts match the current date range or filters.',
            'partySortKey' => 'vendor_name',
            'backToList' => 'Back to purchase receipts',
            'backToReceipt' => 'Back to purchase receipt',
            'modelClass' => PurchaseReceipt::class,
            'loadedAllocateMessage' => 'Allocate the amount paid against unpaid invoices. Any remainder is kept as advance.',
            'emptyCreateInvoicesMessage' => 'This vendor has no unpaid invoices. The full amount will be kept as advance.',
            'loadedAdvanceMessage' => 'Allocate the unallocated advance against this vendor\'s unpaid invoices.',
            'overflowCreateMessage' => 'Allocated amount cannot exceed the amount paid.',
            'selectPartyError' => 'Select a vendor.',
            'amountError' => 'Enter the amount paid in rupees, with up to two decimal places.',
        ];
    }
}
