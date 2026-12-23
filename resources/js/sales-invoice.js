function formatPaise(paise) {
    const amount = Number.parseInt(paise, 10) || 0;
    const sign = amount < 0 ? '-' : '';
    const absolute = Math.abs(amount);
    const rupees = Math.floor(absolute / 100);
    const remainder = String(absolute % 100).padStart(2, '0');

    return `${sign}₹${rupees.toLocaleString('en-IN')}.${remainder}`;
}

function rupeesToPaise(value) {
    const cleaned = String(value ?? '').trim();

    if (cleaned === '') {
        return null;
    }

    if (!/^\d+(\.\d{1,2})?$/.test(cleaned)) {
        return undefined;
    }

    const [whole, fraction = ''] = cleaned.split('.');

    return (Number.parseInt(whole, 10) * 100) + Number.parseInt(fraction.padEnd(2, '0'), 10);
}

function escapeHtml(value) {
    return $('<div>').text(value ?? '').html();
}

function readRows($form) {
    return $form.find('[data-row]').map(function () {
        const productId = Number($(this).find('.js-product').val());
        const quantity = Number($(this).find('.js-quantity').val());

        return {
            row: this,
            productId,
            quantity,
        };
    }).get();
}

function completeItems(rows) {
    return rows
        .filter((row) => row.productId > 0 && row.quantity >= 1)
        .map((row) => ({
            product_id: row.productId,
            quantity: row.quantity,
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
    $('#bill-meta').text(`${invoice.invoice_date || ''} · ${invoice.status || ''}`);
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
        <dt class="text-slate-500">Amount received</dt><dd class="text-right">${formatPaise(invoice.amount_received_paise)}</dd>
        <dt class="text-slate-500">Balance returned</dt><dd class="text-right">${formatPaise(invoice.balance_returned_paise)}</dd>
    `);
    $('#bill-change').text(renderDenominations({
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

    const $rows = $('#invoice-rows');
    const template = document.querySelector('#invoice-row-template');
    let previewRequest = null;
    let previewTimer = null;
    let autoFilledName = '';
    let idempotencyKey = window.crypto?.randomUUID
        ? window.crypto.randomUUID()
        : `${Date.now()}-${Math.random().toString(16).slice(2)}`;

    function addRow() {
        const fragment = template.content.cloneNode(true);
        $rows.append(fragment);
        reindexRows();
        syncProductOptions();
    }

    function syncProductOptions() {
        const selected = $rows.find('.js-product').map(function () {
            return $(this).val();
        }).get().filter(Boolean);

        $rows.find('.js-product').each(function () {
            const current = $(this).val();

            $(this).find('option').each(function () {
                const value = $(this).attr('value');

                if (!value) {
                    return;
                }

                $(this).prop('disabled', selected.includes(value) && value !== current);
            });
        });
    }

    function scheduleQuote() {
        window.clearTimeout(previewTimer);
        previewTimer = window.setTimeout(refreshQuote, 250);
    }

    function reindexRows() {
        $rows.find('[data-row]').each(function (index) {
            $(this).find('.js-product').attr('name', `items[${index}][product_id]`);
            $(this).find('.js-quantity').attr('name', `items[${index}][quantity]`);
        });
    }

    function syncRowPrice($row) {
        const $option = $row.find('.js-product option:selected');
        const price = Number($option.data('price'));

        $row.find('.js-price').text(Number.isFinite(price) && price > 0 ? formatPaise(price) : '—');
    }

    function applyQuote(quote) {
        const lines = quote.lines || [];

        $rows.find('[data-row]').each(function () {
            const productId = Number($(this).find('.js-product').val());
            const line = lines.find((item) => item.product_id === productId);

            $(this).find('.js-line-total').text(line ? formatPaise(line.line_total_paise) : '—');
            syncRowPrice($(this));
        });

        $('#subtotal').text(formatPaise(quote.subtotal_paise));
        $('#tax').text(formatPaise(quote.tax_paise));
        $('#round-off').text(formatPaise(quote.round_off_paise));
        $('#grand-total').text(formatPaise(quote.grand_total_paise));
        $('#balance').text(quote.balance_returned_paise === null || quote.balance_returned_paise === undefined
            ? '—'
            : formatPaise(quote.balance_returned_paise));
        $('#denominations').text(renderDenominations(quote));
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
    }

    function refreshQuote() {
        const items = completeItems(readRows($form));
        const amountReceived = rupeesToPaise($('#amount_received').val());

        if (items.length === 0) {
            clearTotals();

            return;
        }

        if (amountReceived === undefined) {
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
                window.showValidationErrors(xhr.responseJSON.errors, $form);
            }
        });
    }

    function loadLowStock() {
        $.get('/api/products/low-stock').done((response) => {
            const products = response.data || [];
            const $list = $('#low-stock-list');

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
            $('#low-stock-list').html('<li class="text-red-600">Low stock could not be loaded.</li>');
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
                $status.text('Existing customer found. The name was filled in.');
            })
            .fail((xhr) => {
                if (xhr.status === 404) {
                    if ($('#customer_name').val() === autoFilledName) {
                        $('#customer_name').val('');
                    }

                    autoFilledName = '';
                    $status.text('No customer with this email. The name you type will be saved with the bill.');

                    return;
                }

                if (xhr.status !== 422) {
                    $status.text('Customer lookup failed.');
                }
            });
    });

    $rows.on('click', '.js-remove', function () {
        const $row = $(this).closest('[data-row]');

        if ($rows.find('[data-row]').length === 1) {
            $row.find('.js-product').val('');
            $row.find('.js-quantity').val(1);
            syncRowPrice($row);
        } else {
            $row.remove();
        }

        reindexRows();
        syncProductOptions();
        scheduleQuote();
    });

    $rows.on('change input', '.js-product, .js-quantity', function () {
        syncRowPrice($(this).closest('[data-row]'));
        syncProductOptions();
        scheduleQuote();
    });

    $('#amount_received').on('input', scheduleQuote);
    $('#add-product').on('click', function () {
        addRow();
    });

    $form.on('submit', function (event) {
        event.preventDefault();

        const $button = $('#generate-bill');
        const amountReceived = rupeesToPaise($('#amount_received').val());
        const items = completeItems(readRows($form));

        window.clearValidationErrors($form);

        if (amountReceived === undefined) {
            window.showValidationErrors({
                amount_received: ['Enter the amount received in rupees, with up to two decimal places.'],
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
                amount_received: amountReceived ?? 0,
            }),
        }).done((response) => {
            renderBill(response.data, $form.data('pdf-url'));
            $('#submit-status').text('');
        }).fail((xhr) => {
            $button.prop('disabled', false).removeClass('opacity-60');
            $('#submit-status').text('');

            if (xhr.status === 422 && xhr.responseJSON) {
                const errors = { ...(xhr.responseJSON.errors || {}) };

                if (xhr.responseJSON.product_id && !errors.items) {
                    errors.items = [xhr.responseJSON.message];
                }

                window.showValidationErrors(errors, $form);

                if (xhr.responseJSON.product_id) {
                    $rows.find('.js-product').filter(function () {
                        return Number($(this).val()) === Number(xhr.responseJSON.product_id);
                    }).first().closest('[data-field]').append(
                        $('<p>', {
                            class: 'text-sm text-red-600',
                            'data-error-for': 'stock',
                            text: xhr.responseJSON.message,
                        }),
                    );
                }
            }
        });
    });

    $('#print-bill').on('click', function () {
        window.print();
    });

    addRow();
    clearTotals();
    loadLowStock();
}
