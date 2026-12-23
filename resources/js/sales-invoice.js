import {
    bindSearchResultsKeyboard,
    escapeHtml,
    formatPaise,
    initLineItems,
    rupeesToPaise,
} from './line-items';

function completeItems(rows) {
    return rows.filter((row) => row.productId > 0 && row.quantity >= 1).map((row) => ({
        product_id: row.productId,
        quantity: row.quantity,
        ...(Number.isInteger(row.unitPricePaise) ? { unit_price_paise: row.unitPricePaise } : {}),
    }));
}

function renderDenominations(quote) {
    const balance = quote.balance_returned_paise;

    if (balance === null || balance === undefined) {
        return 'Enter an amount received to see the change breakdown.';
    }

    if (balance < 0) {
        return `Short by ${formatPaise(Math.abs(balance))}. The bill cannot be generated until the amount covers the grand total.`;
    }

    if (balance === 0) {
        return 'Exact amount. No change to return.';
    }

    const notes = (quote.change_denominations?.notes || [])
        .map((note) => `${note.count} × ₹${note.denomination_rupees}`)
        .join(', ');
    const paise = quote.change_denominations?.remaining_paise || 0;
    const paiseText = paise > 0 ? `${notes ? ' and ' : ''}${paise} paise` : '';

    return `Return ${formatPaise(balance)}${notes || paiseText ? `: ${notes}${paiseText}` : ''}.`;
}

function renderBill(invoice, pdfBaseUrl) {
    const customer = invoice.customer || {};
    const items = (invoice.items || []).map((item) => `
        <tr>
            <td class="px-3 py-2">${escapeHtml(item.product_name)}</td>
            <td class="px-3 py-2 text-right">${escapeHtml(item.quantity)}</td>
            <td class="px-3 py-2 text-right">${formatPaise(item.unit_price_paise)}</td>
            <td class="px-3 py-2 text-right">${formatPaise(item.line_total_paise)}</td>
        </tr>
    `).join('');

    $('#bill-number').text(invoice.invoice_number);
    $('#bill-meta').text(`${invoice.invoice_date || ''} · ${invoice.status || ''} · ${invoice.payment_status || ''}`);
    $('#bill-customer').html(`<strong>${escapeHtml(customer.name)}</strong><br>${escapeHtml(customer.email)}`);
    $('#bill-items').html(`
        <table class="min-w-full text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-3 py-2">Product</th>
                    <th class="px-3 py-2 text-right">Qty</th>
                    <th class="px-3 py-2 text-right">Price</th>
                    <th class="px-3 py-2 text-right">Total</th>
                </tr>
            </thead>
            <tbody>${items}</tbody>
        </table>
    `);
    $('#bill-totals').html(`
        <dt class="text-slate-500">Subtotal</dt><dd class="text-right">${formatPaise(invoice.subtotal_paise)}</dd>
        <dt class="text-slate-500">Tax</dt><dd class="text-right">${formatPaise(invoice.tax_paise)}</dd>
        <dt class="text-slate-500">Round off</dt><dd class="text-right">${formatPaise(invoice.round_off_paise)}</dd>
        <dt class="font-semibold">Grand total</dt><dd class="text-right font-semibold">${formatPaise(invoice.grand_total_paise)}</dd>
        <dt class="text-slate-500">Payment</dt><dd class="text-right">${escapeHtml(invoice.payment_status || '')}</dd>
        <dt class="text-slate-500">Amount received</dt><dd class="text-right">${formatPaise(invoice.amount_received_paise)}</dd>
        <dt class="text-slate-500">Balance returned</dt><dd class="text-right">${formatPaise(invoice.balance_returned_paise)}</dd>
    `);
    $('#bill-change').text(invoice.payment_status === 'unpaid'
        ? 'This invoice is unpaid.'
        : renderDenominations({
            balance_returned_paise: invoice.balance_returned_paise,
            change_denominations: invoice.change_denominations,
        }));
    $('#download-pdf').attr('href', `${pdfBaseUrl}/${invoice.id}/pdf`);
    $('#sales-invoice-form').addClass('hidden');
    $('#invoice-bill').removeClass('hidden');
}

export function initSalesInvoice() {
    const $form = $('#sales-invoice-form');

    if ($form.length === 0) {
        return;
    }

    const canEditRate = String($form.data('can-edit-rate')) === '1';
    let previewRequest = null;
    let previewTimer = null;
    let autoFilledName = '';
    let idempotencyKey = window.crypto?.randomUUID
        ? window.crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(16).slice(2)}`;

    function scheduleQuote() {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(refreshQuote, 250);
    }

    const lineItems = initLineItems({
        form: $form,
        rateSource: 'price',
        rateField: 'unit_price',
        quantityLimit: 'stock',
        quantityMin: 1,
        canEditRate,
        onChange: scheduleQuote,
    });

    if (!lineItems) {
        return;
    }

    const $rows = lineItems.$rows;

    function isPaid() {
        return $form.find('input[name="payment_status"]:checked').val() === 'paid';
    }

    function syncPaymentFields() {
        const paid = isPaid();

        $('#paid-fields').toggleClass('hidden', !paid);
        $('.js-paid-only').toggleClass('hidden', !paid);

        if (!paid) {
            $('#balance').text('—');
            $('#denominations').text('This invoice will be saved as unpaid.');
        }
    }

    function applyQuote(quote) {
        const lines = quote.lines || [];

        $rows.find('[data-row]').each(function () {
            const productId = Number($(this).find('.js-product').val());
            const line = lines.find((item) => item.product_id === productId);

            if (!line) {
                lineItems.syncLiveLine($(this));

                return;
            }

            $(this).find('.js-tax-percent').text(`${line.tax_percent}%`);
            $(this).find('.js-tax-amount').text(formatPaise(line.line_tax_paise));
            $(this).find('.js-line-total').text(formatPaise(line.line_total_paise));
            lineItems.syncAvailableQty($(this));
        });

        $('#subtotal').text(formatPaise(quote.subtotal_paise));
        $('#tax').text(formatPaise(quote.tax_paise));
        $('#round-off').text(formatPaise(quote.round_off_paise));
        $('#grand-total').text(formatPaise(quote.grand_total_paise));
        $('#balance').text(!isPaid() || quote.balance_returned_paise === null || quote.balance_returned_paise === undefined
            ? '—'
            : formatPaise(quote.balance_returned_paise));
        $('#denominations').text(isPaid()
            ? renderDenominations(quote)
            : 'This invoice will be saved as unpaid.');
        lineItems.updateTotalQty();
    }

    function clearTotals() {
        applyQuote({
            lines: [],
            subtotal_paise: 0,
            tax_paise: 0,
            round_off_paise: 0,
            grand_total_paise: 0,
            balance_returned_paise: null,
            change_denominations: { notes: [], remaining_paise: 0 },
        });
        $('#denominations').text('Enter an amount received to see the change breakdown.');
        lineItems.updateTotalQty();
    }

    function refreshQuote() {
        const rows = lineItems.readRows();
        const items = completeItems(rows);
        const amountReceived = isPaid() ? rupeesToPaise($('#amount_received').val()) : null;

        if (items.length === 0) {
            clearTotals();

            return;
        }

        if (lineItems.completeRows(rows).some((row) => row.unitPricePaise === undefined)) {
            return;
        }

        if (isPaid() && amountReceived === undefined) {
            $('#denominations').text('Enter the amount received in rupees, with up to two decimal places.');

            return;
        }

        if (previewRequest) {
            previewRequest.abort();
        }

        previewRequest = $.ajax({
            url: $form.data('preview-url'),
            method: 'POST',
            data: JSON.stringify({
                items,
                ...(amountReceived === null ? {} : { amount_received: amountReceived }),
            }),
            contentType: 'application/json',
            skipGlobalValidation: true,
        }).done((response) => {
            applyQuote(response.data);
        }).fail((xhr) => {
            if (xhr.statusText === 'abort') {
                return;
            }

            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                showInvoiceValidationErrors(xhr.responseJSON);
            }
        });
    }

    function invoiceStatus(invoice) {
        return typeof invoice.status === 'object' ? invoice.status?.value : invoice.status;
    }

    function invoiceOutstandingPaise(invoice) {
        if (invoiceStatus(invoice) !== 'posted') {
            return 0;
        }

        const paid = (invoice.payments || []).reduce((sum, payment) => sum + (Number(payment.amount_paise) || 0), 0);

        return Math.max(0, (Number(invoice.grand_total_paise) || 0) - paid);
    }

    function setOutstanding(amountPaise, message) {
        $('#ledger-outstanding').text(formatPaise(amountPaise));
        $('#ledger-outstanding-status').text(message);
    }

    function loadOutstanding(email) {
        if (!email) {
            setOutstanding(0, 'Select a customer to load the outstanding balance.');

            return;
        }

        setOutstanding(0, 'Loading outstanding…');

        const ordersUrl = `${$form.data('orders-url')}/${encodeURIComponent(email)}/orders`;
        let page = 1;
        let outstanding = 0;

        function loadPage() {
            $.get(ordersUrl, { page })
                .done((response) => {
                    (response.data || []).forEach((invoice) => {
                        outstanding += invoiceOutstandingPaise(invoice);
                    });

                    const lastPage = Number(response.meta?.last_page || 1);

                    if (page < lastPage) {
                        page += 1;
                        loadPage();

                        return;
                    }

                    setOutstanding(
                        outstanding,
                        outstanding > 0
                            ? 'Posted invoices still unpaid or partially paid.'
                            : 'No outstanding balance for this customer.',
                    );
                })
                .fail((xhr) => {
                    if (xhr.status === 404) {
                        setOutstanding(0, 'No customer ledger found for this email.');

                        return;
                    }

                    setOutstanding(0, 'Outstanding balance could not be loaded.');
                });
        }

        loadPage();
    }

    function customers() {
        const raw = document.getElementById('invoice-customers')?.textContent || '[]';

        try {
            return JSON.parse(raw);
        } catch {
            return [];
        }
    }

    function renderCustomerResults(query) {
        const needle = query.trim().toLowerCase();
        const matches = customers().filter((customer) => {
            if (needle === '') {
                return true;
            }

            return String(customer.name || '').toLowerCase().includes(needle)
                || String(customer.email || '').toLowerCase().includes(needle);
        }).slice(0, 8);
        const $results = $('#customer-search-results');

        if (matches.length === 0) {
            $results.html('<li class="px-3 py-2 text-sm text-slate-500">No matching customers.</li>').removeClass('hidden');

            return;
        }

        $results.html(matches.map((customer) => `
            <li>
                <button
                    type="button"
                    class="flex w-full flex-col px-3 py-2 text-left text-sm outline-none hover:bg-slate-50 focus:bg-slate-50"
                    data-customer-email="${escapeHtml(customer.email)}"
                    data-customer-name="${escapeHtml(customer.name)}"
                >
                    <span class="font-medium text-slate-900">${escapeHtml(customer.name)}</span>
                    <span class="text-xs text-slate-500">${escapeHtml(customer.email)}</span>
                </button>
            </li>
        `).join('')).removeClass('hidden');
    }

    function selectCustomer(email, name) {
        autoFilledName = name;
        $('#customer_search').val(name);
        $('#customer_email').val(email);
        $('#customer_name').val(name);
        $('#customer-search-results').addClass('hidden').empty();
        $('#customer-lookup-status').text('Existing customer found. The name was filled in.');
        loadOutstanding(email);
    }

    function showInvoiceValidationErrors(payload) {
        const errors = { ...(payload.errors || {}) };
        const rowErrors = {};
        const otherErrors = {};

        Object.entries(errors).forEach(([field, messages]) => {
            if (field === 'items' && payload.product_id) {
                return;
            }

            if (field === 'items' || field.startsWith('items.')) {
                rowErrors[field] = messages;

                return;
            }

            otherErrors[field] = messages;
        });

        window.clearValidationErrors($form);

        if (Object.keys(otherErrors).length) {
            window.showValidationErrors(otherErrors, $form);
        }

        const submittedRows = lineItems.completeRows(lineItems.readRows());

        Object.entries(rowErrors).forEach(([field, messages]) => {
            const message = Array.isArray(messages) ? messages[0] : messages;
            const match = field.match(/^items\.(\d+)\.(.+)$/);
            const $error = $('<p>', {
                class: 'text-sm text-red-600',
                'data-error-for': field,
                text: message,
            });

            if (!match) {
                $form.find('[data-items-error]').append($error);

                return;
            }

            const submitted = submittedRows[Number(match[1])];
            const $row = submitted ? $(submitted.row) : $();
            const attribute = match[2];
            const $field = attribute === 'product_id'
                ? $row.find('.js-product-search')
                : attribute === 'quantity'
                    ? $row.find('.js-quantity')
                    : $row.find('.js-rate');

            if ($field.length) {
                $field.addClass('border-red-500');
                $field.closest('[data-field]').append($error);

                return;
            }

            $form.find('[data-items-error]').append($error);
        });

        if (payload.product_id && payload.message) {
            const $row = $rows.find('[data-row]').filter(function () {
                return Number($(this).find('.js-product').val()) === Number(payload.product_id);
            }).first();

            if ($row.length) {
                $row.find('[data-product-picker]').append(
                    $('<p>', {
                        class: 'text-sm text-red-600',
                        'data-error-for': 'stock',
                        text: payload.message,
                    }),
                );
            }
        }
    }

    function loadLowStock() {
        const $list = $('#low-stock-list');
        $list.html('<li>Loading low stock…</li>');

        $.get('/api/products/low-stock').done((response) => {
            const products = response.data || [];

            if (products.length === 0) {
                $list.html('<li>No products are at or below the low-stock threshold.</li>');

                return;
            }

            $list.html(products.map((product) => `
                <li class="flex items-center justify-between gap-3 rounded-md bg-amber-50 px-3 py-2 text-amber-900">
                    <span>${escapeHtml(product.name)}<span class="block text-xs text-amber-700">${escapeHtml(product.code)}</span></span>
                    <span class="font-semibold">${escapeHtml(product.stock_on_hand)}</span>
                </li>
            `).join(''));
        }).fail(() => {
            $list.html('<li class="text-red-600">Low stock could not be loaded.</li>');
        });
    }

    $('#customer_email').on('blur', function () {
        const email = $(this).val().trim();
        const $status = $('#customer-lookup-status');

        if (email === '') {
            $status.text('');

            return;
        }

        $.get($form.data('lookup-url'), { email })
            .done((response) => {
                autoFilledName = response.data.name;
                $('#customer_name').val(autoFilledName);
                $('#customer_search').val(autoFilledName);
                $status.text('Existing customer found. The name was filled in.');
                loadOutstanding(email);
            })
            .fail((xhr) => {
                if (xhr.status === 404) {
                    if ($('#customer_name').val() === autoFilledName) {
                        $('#customer_name').val('');
                    }

                    autoFilledName = '';
                    $status.text('No customer with this email. The name you type will be saved with the bill.');
                    loadOutstanding('');
                    $('#ledger-outstanding-status').text('No customer ledger found for this email.');

                    return;
                }

                if (xhr.status !== 422) {
                    $status.text('Customer lookup failed.');
                }
            });
    });

    $('#customer_search').on('focus click', function () {
        renderCustomerResults('');
    });

    $('#customer_search').on('input', function () {
        renderCustomerResults($(this).val());
    });

    $('#customer-search-results').on('click', '[data-customer-email]', function () {
        selectCustomer($(this).data('customer-email'), $(this).data('customer-name'));
    });

    bindSearchResultsKeyboard(
        $('#customer_search'),
        $('#customer-search-results'),
        '[data-customer-email]',
        () => renderCustomerResults($('#customer_search').val()),
        ($choice) => selectCustomer($choice.data('customer-email'), $choice.data('customer-name')),
    );

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-customer-picker]').length) {
            return;
        }

        $('#customer-search-results').addClass('hidden');
    });

    $('#amount_received').on('input', scheduleQuote);
    $form.on('change', 'input[name="payment_status"]', function () {
        syncPaymentFields();
        scheduleQuote();
    });
    $('#show-low-stock').on('click', loadLowStock);

    $form.on('submit', function (event) {
        event.preventDefault();

        const $button = $('#generate-bill');
        const paid = isPaid();
        const amountReceived = paid ? rupeesToPaise($('#amount_received').val()) : 0;
        const rows = lineItems.readRows();
        const items = completeItems(rows);

        window.clearValidationErrors($form);

        if (paid && amountReceived === undefined) {
            window.showValidationErrors({
                amount_received: ['Enter the amount received in rupees, with up to two decimal places.'],
            }, $form);

            return;
        }

        if (lineItems.completeRows(rows).some((row) => row.unitPricePaise === undefined || row.unitPricePaise === null)) {
            window.showValidationErrors({
                items: ['Enter each rate in rupees, with up to two decimal places.'],
            }, $form);

            return;
        }

        if (items.length === 0) {
            window.showValidationErrors({
                items: ['Add at least one product.'],
            }, $form);

            return;
        }

        $button.prop('disabled', true).addClass('opacity-60');
        $('#submit-status').text('Generating bill…');

        $.ajax({
            url: $form.data('order-url'),
            method: 'POST',
            contentType: 'application/json',
            skipGlobalValidation: true,
            headers: {
                'Idempotency-Key': idempotencyKey,
            },
            data: JSON.stringify({
                customer_email: $('#customer_email').val().trim(),
                customer_name: $('#customer_name').val().trim(),
                items,
                payment_status: paid ? 'paid' : 'unpaid',
                ...(paid ? {
                    payment_method: $('#payment_mode').val(),
                    amount_received: amountReceived ?? 0,
                } : {
                    amount_received: 0,
                }),
            }),
        }).done((response) => {
            renderBill(response.data, $form.data('pdf-url'));
            $('#submit-status').text('');
        }).fail((xhr) => {
            $button.prop('disabled', false).removeClass('opacity-60');
            $('#submit-status').text('');

            if (xhr.status === 422 && xhr.responseJSON) {
                showInvoiceValidationErrors(xhr.responseJSON);
            }
        });
    });

    $('#print-bill').on('click', function () {
        window.print();
    });

    clearTotals();
    syncPaymentFields();
    loadOutstanding('');
}

function readInvoiceCustomers() {
    const raw = document.getElementById('invoice-customers')?.textContent || '[]';

    try {
        return JSON.parse(raw);
    } catch {
        return [];
    }
}

function renderEditCustomerResults(query) {
    const needle = String(query || '').trim().toLowerCase();
    const matches = readInvoiceCustomers().filter((customer) => {
        if (needle === '') {
            return true;
        }

        return String(customer.name || '').toLowerCase().includes(needle)
            || String(customer.email || '').toLowerCase().includes(needle);
    }).slice(0, 8);
    const $results = $('#customer-search-results');

    if (matches.length === 0) {
        $results.html('<li class="px-3 py-2 text-sm text-slate-500">No matching customers.</li>').removeClass('hidden');

        return;
    }

    $results.html(matches.map((customer) => `
        <li>
            <button
                type="button"
                class="flex w-full flex-col px-3 py-2 text-left text-sm outline-none hover:bg-slate-50 focus:bg-slate-50"
                data-customer-id="${escapeHtml(customer.id)}"
                data-customer-email="${escapeHtml(customer.email)}"
                data-customer-name="${escapeHtml(customer.name)}"
            >
                <span class="font-medium text-slate-900">${escapeHtml(customer.name)}</span>
                <span class="text-xs text-slate-500">${escapeHtml(customer.email)}</span>
            </button>
        </li>
    `).join('')).removeClass('hidden');
}

function invoiceStatusValue(invoice) {
    return typeof invoice.status === 'object' ? invoice.status?.value : invoice.status;
}

function invoiceOutstandingPaise(invoice) {
    if (invoiceStatusValue(invoice) !== 'posted') {
        return 0;
    }

    const paid = (invoice.payments || []).reduce((sum, payment) => sum + (Number(payment.amount_paise) || 0), 0);

    return Math.max(0, (Number(invoice.grand_total_paise) || 0) - paid);
}

function loadEditOutstanding($form, email) {
    if (!email) {
        $('#ledger-outstanding').text(formatPaise(0));
        $('#ledger-outstanding-status').text('Select a customer to load the outstanding balance.');

        return;
    }

    $('#ledger-outstanding').text(formatPaise(0));
    $('#ledger-outstanding-status').text('Loading outstanding…');

    const ordersUrl = `${$form.data('orders-url')}/${encodeURIComponent(email)}/orders`;
    let page = 1;
    let outstanding = 0;

    function loadPage() {
        $.get(ordersUrl, { page })
            .done((response) => {
                (response.data || []).forEach((invoice) => {
                    outstanding += invoiceOutstandingPaise(invoice);
                });

                const lastPage = Number(response.meta?.last_page || 1);

                if (page < lastPage) {
                    page += 1;
                    loadPage();

                    return;
                }

                $('#ledger-outstanding').text(formatPaise(outstanding));
                $('#ledger-outstanding-status').text(
                    outstanding > 0
                        ? 'Posted invoices still unpaid or partially paid.'
                        : 'No outstanding balance for this customer.',
                );
            })
            .fail((xhr) => {
                $('#ledger-outstanding').text(formatPaise(0));
                $('#ledger-outstanding-status').text(
                    xhr.status === 404
                        ? 'No customer ledger found for this email.'
                        : 'Outstanding balance could not be loaded.',
                );
            });
    }

    loadPage();
}

function loadEditLowStock() {
    const $list = $('#low-stock-list');
    $list.html('<li>Loading low stock…</li>');

    $.get('/api/products/low-stock').done((response) => {
        const products = response.data || [];

        if (products.length === 0) {
            $list.html('<li>No products are at or below the low-stock threshold.</li>');

            return;
        }

        $list.html(products.map((product) => `
            <li class="flex items-center justify-between gap-3 rounded-md bg-amber-50 px-3 py-2 text-amber-900">
                <span>${escapeHtml(product.name)}<span class="block text-xs text-amber-700">${escapeHtml(product.code)}</span></span>
                <span class="font-semibold">${escapeHtml(product.stock_on_hand)}</span>
            </li>
        `).join(''));
    }).fail(() => {
        $list.html('<li class="text-red-600">Low stock could not be loaded.</li>');
    });
}

function disableEmptyInvoiceRows($form, lineItems) {
    lineItems.reindexRows();

    $form.find('[data-row]').each(function () {
        if (!$(this).find('.js-product').val()) {
            $(this).find('.js-product, .js-quantity, .js-rate').prop('disabled', true);
        }
    });
}

export function initSalesInvoiceEdit() {
    const $form = $('#sales-invoice-edit-form');

    if ($form.length === 0) {
        return;
    }

    const canEditRate = String($form.data('can-edit-rate')) === '1';
    const lineItems = initLineItems({
        form: $form,
        rateSource: 'price',
        rateField: 'unit_price',
        quantityLimit: 'stock',
        quantityMin: 1,
        canEditRate,
    });

    if (!lineItems) {
        return;
    }

    function selectCustomer(id, email, name) {
        $('#customer_id').val(id);
        $('#customer_search').val(name);
        $('#customer_email').val(email);
        $('#customer_name').val(name);
        $('#customer-search-results').addClass('hidden').empty();
        $('#customer-lookup-status').text('Existing customer selected.');
        loadEditOutstanding($form, email);
    }

    $('#customer_search').on('focus click', function () {
        renderEditCustomerResults('');
    });

    $('#customer_search').on('input', function () {
        $('#customer_id').val('');
        renderEditCustomerResults($(this).val());
    });

    $('#customer-search-results').on('click', '[data-customer-id]', function () {
        selectCustomer($(this).data('customer-id'), $(this).data('customer-email'), $(this).data('customer-name'));
    });

    bindSearchResultsKeyboard(
        $('#customer_search'),
        $('#customer-search-results'),
        '[data-customer-id]',
        () => renderEditCustomerResults($('#customer_search').val()),
        ($choice) => selectCustomer($choice.data('customer-id'), $choice.data('customer-email'), $choice.data('customer-name')),
    );

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-customer-picker]').length) {
            return;
        }

        $('#customer-search-results').addClass('hidden');
    });

    $('#show-low-stock').on('click', loadEditLowStock);
    loadEditOutstanding($form, $('#customer_email').val());

    $form.on('submit', function (event) {
        event.preventDefault();

        const $button = $('#update-sales-invoice');
        const rows = lineItems.completeRows(lineItems.readRows());

        window.clearValidationErrors($form);

        if (!$('#customer_id').val()) {
            window.showValidationErrors({
                customer_id: ['Select a customer.'],
            }, $form);

            return;
        }

        if (rows.some((row) => row.unitPricePaise === undefined || row.unitPricePaise === null)) {
            window.showValidationErrors({
                items: ['Enter each rate in rupees, with up to two decimal places.'],
            }, $form);

            return;
        }

        if (rows.length === 0) {
            window.showValidationErrors({
                items: ['Add at least one product.'],
            }, $form);

            return;
        }

        disableEmptyInvoiceRows($form, lineItems);
        $button.prop('disabled', true).addClass('opacity-60');
        $('#submit-status').text('Updating invoice…');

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
