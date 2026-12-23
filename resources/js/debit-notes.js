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
}
