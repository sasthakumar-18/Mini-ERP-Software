import { initLineItems } from './line-items';

export function initCreditNotePages() {
    $('#credit-note-invoice').on('change', function () {
        const invoiceId = $(this).val();
        const url = new URL(window.location.href);

        if (invoiceId) {
            url.searchParams.set('sales_invoice_id', invoiceId);
        } else {
            url.searchParams.delete('sales_invoice_id');
        }

        window.location = url.toString();
    });

    const $form = $('#credit-note-form');

    if ($form.length === 0) {
        return;
    }

    initLineItems({
        form: $form,
        rateSource: 'price',
        rateField: 'unit_price',
        quantityLimit: 'sold',
        quantityMin: 0,
        canEditRate: false,
        lockProducts: true,
        mergeDuplicates: false,
        invoiceItemField: 'sales_invoice_item_id',
    });
}
