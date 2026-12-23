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
}
