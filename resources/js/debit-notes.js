import { initLineItems } from './line-items';

export function initDebitNotePages() {
    $('#debit-note-invoice').on('change', function () {
        const invoiceId = $(this).val();
        const url = new URL(window.location.href);

        if (invoiceId) {
            url.searchParams.set('purchase_invoice_id', invoiceId);
        } else {
            url.searchParams.delete('purchase_invoice_id');
        }

        window.location = url.toString();
    });

    const $form = $('#debit-note-form');

    if ($form.length === 0) {
        return;
    }

    initLineItems({
        form: $form,
        rateSource: 'cost',
        rateField: 'unit_cost',
        quantityLimit: 'purchased',
        quantityMin: 0,
        canEditRate: false,
        lockProducts: true,
        mergeDuplicates: false,
        invoiceItemField: 'purchase_invoice_item_id',
    });
}
