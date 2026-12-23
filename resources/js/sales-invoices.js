function reindexEditRows() {
    $('#invoice-edit-rows [data-edit-row]').each(function (index) {
        $(this).find('[name]').each(function () {
            const name = $(this).attr('name');

            if (!name) {
                return;
            }

            $(this).attr('name', name.replace(/items\[\d+]/, `items[${index}]`));
        });
    });
}

export function initSalesInvoicePages() {
    $(document).on('click', '[data-cancel-url]', function () {
        const $button = $(this);

        $('#cancel-invoice-message').text(
            $button.data('cancel-message')
                || `Cancel ${$button.data('cancel-name')}? Posted documents stay on record and stock is reversed.`,
        );
        $('#cancel-invoice-form').attr('action', $button.data('cancel-url'));
        $('#cancel-invoice-form').find('[name="cancel_reason"]').val('');
        window.clearValidationErrors($('#cancel-invoice-form'));
    });

    $('#add-invoice-item').on('click', function () {
        const template = document.getElementById('invoice-edit-row-template');

        if (!template) {
            return;
        }

        $('#invoice-edit-rows').append(template.content.cloneNode(true));
        reindexEditRows();
    });

    $(document).on('click', '.js-remove-item', function () {
        const $rows = $('#invoice-edit-rows [data-edit-row]');

        if ($rows.length === 1) {
            return;
        }

        $(this).closest('[data-edit-row]').remove();
        reindexEditRows();
    });
}
