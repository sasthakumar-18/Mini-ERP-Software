import { bindSearchResultsKeyboard, escapeHtml, formatPaise, initLineItems } from './line-items';

function vendors() {
    const raw = document.getElementById('invoice-vendors')?.textContent || '[]';

    try {
        return JSON.parse(raw);
    } catch {
        return [];
    }
}

function renderVendorResults(query) {
    const needle = String(query || '').trim().toLowerCase();
    const matches = vendors().filter((vendor) => {
        if (needle === '') {
            return true;
        }

        return String(vendor.name || '').toLowerCase().includes(needle);
    }).slice(0, 8);
    const $results = $('#vendor-search-results');

    if (matches.length === 0) {
        $results.html('<li class="px-3 py-2 text-sm text-slate-500">No matching vendors.</li>').removeClass('hidden');

        return;
    }

    $results.html(matches.map((vendor) => `
        <li>
            <button
                type="button"
                class="flex w-full flex-col px-3 py-2 text-left text-sm outline-none hover:bg-slate-50 focus:bg-slate-50"
                data-vendor-id="${escapeHtml(vendor.id)}"
                data-vendor-name="${escapeHtml(vendor.name)}"
            >
                <span class="font-medium text-slate-900">${escapeHtml(vendor.name)}</span>
            </button>
        </li>
    `).join('')).removeClass('hidden');
}

function selectVendor(id, name) {
    $('#vendor_search').val(name);
    $('#vendor_id').val(id).trigger('change');
    $('#vendor-search-results').addClass('hidden').empty();
    loadVendorOutstanding(id);
}

function setVendorOutstanding(amountPaise, message) {
    $('#ledger-outstanding').text(formatPaise(amountPaise));
    $('#ledger-outstanding-status').text(message);
}

function loadVendorOutstanding(vendorId) {
    const outstandingUrl = String($('#purchase-invoice-form, #purchase-invoice-edit-form').first().data('outstanding-url') || '');

    if (!vendorId) {
        setVendorOutstanding(0, 'Select a vendor to load the outstanding balance.');

        return;
    }

    if (!outstandingUrl) {
        return;
    }

    setVendorOutstanding(0, 'Loading outstanding…');

    $.get(`${outstandingUrl}/${encodeURIComponent(vendorId)}/outstanding`)
        .done((response) => {
            const outstanding = Number(response.outstanding_paise) || 0;

            setVendorOutstanding(
                outstanding,
                outstanding > 0
                    ? 'Posted invoices still unpaid or partially paid.'
                    : 'No outstanding balance for this vendor.',
            );
        })
        .fail(() => {
            setVendorOutstanding(0, 'Outstanding balance could not be loaded.');
        });
}

export function initPurchaseInvoice() {
    const $form = $('#purchase-invoice-form, #purchase-invoice-edit-form').first();
    const isEdit = $form.is('#purchase-invoice-edit-form');

    if ($form.length === 0) {
        return;
    }

    const lineItems = initLineItems({
        form: $form,
        rateSource: 'cost',
        rateField: 'unit_cost',
        quantityLimit: 'none',
        quantityMin: 1,
        canEditRate: true,
    });

    if (!lineItems) {
        return;
    }

    loadVendorOutstanding($('#vendor_id').val());

    $('#vendor_search').on('focus click', function () {
        renderVendorResults('');
    });

    $('#vendor_search').on('input', function () {
        $('#vendor_id').val('');
        renderVendorResults($(this).val());
        loadVendorOutstanding('');
    });

    $('#vendor-search-results').on('click', '[data-vendor-id]', function () {
        selectVendor($(this).data('vendor-id'), $(this).data('vendor-name'));
    });

    bindSearchResultsKeyboard(
        $('#vendor_search'),
        $('#vendor-search-results'),
        '[data-vendor-id]',
        () => renderVendorResults($('#vendor_search').val()),
        ($choice) => selectVendor($choice.data('vendor-id'), $choice.data('vendor-name')),
    );

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-vendor-picker]').length) {
            return;
        }

        $('#vendor-search-results').addClass('hidden');
    });

    $form.on('submit', function (event) {
        event.preventDefault();

        const $button = $('#save-purchase-invoice');
        const rows = lineItems.completeRows(lineItems.readRows());

        window.clearValidationErrors($form);

        if (!$('#vendor_id').val()) {
            window.showValidationErrors({
                vendor_id: ['Select a vendor.'],
            }, $form);

            return;
        }

        if (rows.some((row) => row.unitPricePaise === undefined || row.unitPricePaise === null)) {
            window.showValidationErrors({
                items: ['Enter the unit cost in rupees, with up to two decimal places.'],
            }, $form);

            return;
        }

        if (rows.length === 0) {
            window.showValidationErrors({
                items: ['Add at least one product.'],
            }, $form);

            return;
        }

        $rowsCleanup($form, lineItems);
        $button.prop('disabled', true).addClass('opacity-60');
        $('#submit-status').text(isEdit ? 'Updating invoice…' : 'Saving draft…');

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            skipGlobalValidation: true,
        }).done((response) => {
            window.location = response.redirect;
        }).fail((xhr) => {
            $form.find('[data-row] .js-product, [data-row] .js-quantity, [data-row] .js-rate').prop('disabled', false);
            $button.prop('disabled', false).removeClass('opacity-60');
            $('#submit-status').text('');

            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                window.showValidationErrors(xhr.responseJSON.errors, $form);
            } else if (xhr.status === 422 && xhr.responseJSON?.message) {
                $form.prepend($('<p>', {
                    class: 'text-sm text-red-600',
                    'data-error-for': 'form',
                    text: xhr.responseJSON.message,
                }));
            }
        });
    });
}

function $rowsCleanup($form, lineItems) {
    lineItems.reindexRows();

    $form.find('[data-row]').each(function () {
        if (!$(this).find('.js-product').val()) {
            $(this).find('.js-product, .js-quantity, .js-rate').prop('disabled', true);
        }
    });
}
