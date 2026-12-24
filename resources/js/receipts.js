import {
    bindSearchResultsKeyboard,
    escapeHtml,
    formatPaise,
    paiseToRupeeInput,
    rupeesToPaise,
} from './line-items';

function readJsonScript(id, fallback) {
    const node = document.getElementById(id);

    if (!node) {
        return fallback;
    }

    try {
        return JSON.parse(node.textContent || 'null') ?? fallback;
    } catch {
        return fallback;
    }
}

function formatInvoiceDate(value) {
    if (!value) {
        return '—';
    }

    const [year, month, day] = String(value).split('-');

    if (!year || !month || !day) {
        return escapeHtml(value);
    }

    return `${day}-${month}-${year.slice(-2)}`;
}

function amountPaise() {
    const parsed = rupeesToPaise($('[data-receipt-amount]').val());

    return Number.isInteger(parsed) ? parsed : 0;
}

function rowAllocationPaise($row) {
    const parsed = rupeesToPaise($row.find('[data-allocate-amount]').val());

    return Number.isInteger(parsed) ? parsed : 0;
}

function allocatedPaise() {
    let total = 0;

    $('#receipt-invoice-rows [data-receipt-row]').each(function () {
        total += rowAllocationPaise($(this));
    });

    return total;
}

function remainingPaise($exceptRow, availablePaise) {
    let allocated = 0;

    $('#receipt-invoice-rows [data-receipt-row]').each(function () {
        if ($exceptRow && this === $exceptRow.get(0)) {
            return;
        }

        allocated += rowAllocationPaise($(this));
    });

    return Math.max(0, availablePaise() - allocated);
}

function setRowAmount($row, paise) {
    const $input = $row.find('[data-allocate-amount]');
    const $checkbox = $row.find('[data-allocate-toggle]');

    if (paise > 0) {
        $input.val(paiseToRupeeInput(paise));
        $checkbox.prop('checked', true);
    } else {
        $input.val('');
        $checkbox.prop('checked', false);
    }
}

function refreshFooter(availablePaise) {
    const received = availablePaise();
    const allocated = allocatedPaise();
    const unallocated = received - allocated;
    const overflow = allocated > received;

    $('#footer-amount').text(formatPaise(received));
    $('#footer-allocated').text(formatPaise(allocated));
    $('#footer-unallocated').text(formatPaise(Math.max(0, unallocated)));
    $('#allocation-overflow').toggleClass('hidden', !overflow);
    $('#save-receipt').prop('disabled', overflow);

    return !overflow;
}

function showRowError($row, message) {
    $row.find('[data-row-error]').remove();

    if (!message) {
        $row.find('[data-allocate-amount]').removeClass('border-red-500');
        return;
    }

    $row.find('[data-allocate-amount]').addClass('border-red-500');
    $row.find('[data-allocate-cell]').append($('<p>', {
        class: 'mt-1 text-xs text-red-600',
        'data-row-error': '1',
        text: message,
    }));
}

function settledPaise(invoice) {
    if (invoice.settled_paise !== undefined && invoice.settled_paise !== null) {
        return Number(invoice.settled_paise) || 0;
    }

    return (Number(invoice.paid_paise) || 0)
        + (Number(invoice.credited_paise) || 0)
        + (Number(invoice.debited_paise) || 0);
}

function renderInvoiceRows(invoices, oldAllocations, availablePaise, noUnpaidMessage) {
    const $body = $('#receipt-invoice-rows');
    const allocationsByInvoice = {};

    (oldAllocations || []).forEach((allocation) => {
        const invoiceId = Number(allocation.invoice_id);

        if (invoiceId > 0) {
            allocationsByInvoice[invoiceId] = allocation.amount;
        }
    });

    if (!invoices.length) {
        $body.html(`<tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">${escapeHtml(noUnpaidMessage)}</td></tr>`);
        refreshFooter(availablePaise);

        return;
    }

    $body.html(invoices.map((invoice, index) => {
        const overdue = Number(invoice.days_overdue) > 0
            ? `<span class="ml-2 inline-flex items-center rounded-full bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 ring-1 ring-inset ring-red-600/20">Overdue ${escapeHtml(invoice.days_overdue)}d</span>`
            : '';
        const oldAmount = allocationsByInvoice[invoice.id] ?? '';

        return `
            <tr data-receipt-row data-invoice-id="${escapeHtml(invoice.id)}" data-balance-paise="${escapeHtml(invoice.balance_paise)}">
                <td class="px-3 py-2">
                    <input type="checkbox" data-allocate-toggle class="rounded border-slate-300 text-teal-600 focus:ring-teal-500" aria-label="Allocate ${escapeHtml(invoice.invoice_number)}">
                </td>
                <td class="whitespace-nowrap px-3 py-2 font-medium text-slate-900">${escapeHtml(invoice.invoice_number)}</td>
                <td class="whitespace-nowrap px-3 py-2">${formatInvoiceDate(invoice.invoice_date)}</td>
                <td class="whitespace-nowrap px-3 py-2">${formatInvoiceDate(invoice.due_date)}${overdue}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right">${formatPaise(invoice.grand_total_paise)}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right">${formatPaise(settledPaise(invoice))}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right">${formatPaise(invoice.balance_paise)}</td>
                <td class="px-3 py-2 text-right" data-allocate-cell>
                    <input type="hidden" name="allocations[${index}][invoice_id]" value="${escapeHtml(invoice.id)}" data-allocation-invoice>
                    <input
                        type="text"
                        inputmode="decimal"
                        name="allocations[${index}][amount]"
                        value="${escapeHtml(oldAmount)}"
                        data-allocate-amount
                        class="w-28 rounded-md border border-slate-300 px-2 py-1 text-right text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                    >
                </td>
            </tr>
        `;
    }).join(''));

    $body.find('[data-receipt-row]').each(function () {
        const $row = $(this);
        const paise = rowAllocationPaise($row);

        $row.find('[data-allocate-toggle]').prop('checked', paise > 0);
        syncAllocationInputs($row);
    });

    refreshFooter(availablePaise);
}

function syncAllocationInputs($row) {
    const include = rowAllocationPaise($row) > 0;

    $row.find('[data-allocation-invoice]').prop('disabled', !include);
    $row.find('[data-allocate-amount]').prop('disabled', false);
}

function reindexAllocations() {
    $('#receipt-invoice-rows [data-receipt-row]').each(function (index) {
        const $row = $(this);

        $row.find('[data-allocation-invoice]').attr('name', `allocations[${index}][invoice_id]`);
        $row.find('[data-allocate-amount]').attr('name', `allocations[${index}][amount]`);
        syncAllocationInputs($row);
    });
}

function validateAllocationRows() {
    let valid = true;

    $('#receipt-invoice-rows [data-receipt-row]').each(function () {
        const $row = $(this);
        const raw = String($row.find('[data-allocate-amount]').val() ?? '').trim();

        if (raw === '') {
            showRowError($row, '');
            return;
        }

        const paise = rupeesToPaise(raw);
        const balance = Number($row.data('balance-paise')) || 0;

        if (paise === undefined || paise === null) {
            showRowError($row, 'Enter the allocation in rupees, with up to two decimal places.');
            valid = false;
            return;
        }

        if (paise > balance) {
            showRowError($row, 'Allocation cannot exceed the outstanding balance.');
            valid = false;
            return;
        }

        showRowError($row, '');
    });

    return valid;
}

function bindAllocationControls(availablePaise) {
    $('#receipt-invoice-rows').on('change', '[data-allocate-toggle]', function () {
        const $row = $(this).closest('[data-receipt-row]');
        const balance = Number($row.data('balance-paise')) || 0;

        if ($(this).is(':checked')) {
            setRowAmount($row, Math.min(balance, remainingPaise($row, availablePaise)));
        } else {
            setRowAmount($row, 0);
        }

        syncAllocationInputs($row);
        showRowError($row, '');
        refreshFooter(availablePaise);
    });

    $('#receipt-invoice-rows').on('input', '[data-allocate-amount]', function () {
        const $row = $(this).closest('[data-receipt-row]');
        const paise = rowAllocationPaise($row);
        const balance = Number($row.data('balance-paise')) || 0;

        $row.find('[data-allocate-toggle]').prop('checked', paise > 0);

        if (String($(this).val() ?? '').trim() !== '' && rupeesToPaise($(this).val()) === undefined) {
            showRowError($row, 'Enter the allocation in rupees, with up to two decimal places.');
        } else if (paise > balance) {
            showRowError($row, 'Allocation cannot exceed the outstanding balance.');
        } else {
            showRowError($row, '');
        }

        syncAllocationInputs($row);
        refreshFooter(availablePaise);
    });

    $('#auto-allocate').on('click', function () {
        let remaining = availablePaise();

        $('#receipt-invoice-rows [data-receipt-row]').each(function () {
            const $row = $(this);
            const balance = Number($row.data('balance-paise')) || 0;
            const allocation = Math.min(balance, remaining);

            setRowAmount($row, allocation);
            syncAllocationInputs($row);
            showRowError($row, '');
            remaining -= allocation;
        });

        refreshFooter(availablePaise);
    });

    $('#clear-allocations').on('click', function () {
        $('#receipt-invoice-rows [data-receipt-row]').each(function () {
            const $row = $(this);

            setRowAmount($row, 0);
            syncAllocationInputs($row);
            showRowError($row, '');
        });

        refreshFooter(availablePaise);
    });
}

function submitAllocationForm($form, availablePaise, overflowMessage, extraValidate) {
    $form.on('submit', function (event) {
        event.preventDefault();

        const $button = $('#save-receipt');

        window.clearValidationErrors($form);
        $form.find('[data-row-error]').remove();
        $('#allocations-error').addClass('hidden').text('');

        const errors = extraValidate ? extraValidate() : {};
        const rowsValid = validateAllocationRows();
        const received = availablePaise();
        let valid = rowsValid && Object.keys(errors).length === 0;

        if (allocatedPaise() > received) {
            errors.allocations = [overflowMessage];
            valid = false;
        }

        if (Object.keys(errors).length) {
            window.showValidationErrors(errors, $form);

            if (errors.allocations) {
                $('#allocations-error').removeClass('hidden').text(errors.allocations[0]);
            }
        }

        if (!valid || !refreshFooter(availablePaise)) {
            return;
        }

        reindexAllocations();
        $('#receipt-invoice-rows [data-receipt-row]').each(function () {
            const $row = $(this);

            if (rowAllocationPaise($row) <= 0) {
                $row.find('[data-allocate-amount]').prop('disabled', true);
            }
        });
        $button.prop('disabled', true).addClass('opacity-60');

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            skipGlobalValidation: true,
        }).done((response) => {
            window.location = response.redirect;
        }).fail((xhr) => {
            $button.prop('disabled', false).removeClass('opacity-60');
            $('#receipt-invoice-rows [data-allocate-amount]').prop('disabled', false);
            refreshFooter(availablePaise);

            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                window.showValidationErrors(xhr.responseJSON.errors, $form);

                const $allocatedRows = $('#receipt-invoice-rows [data-receipt-row]').filter(function () {
                    return rowAllocationPaise($(this)) > 0;
                });

                Object.entries(xhr.responseJSON.errors).forEach(([field, messages]) => {
                    const match = String(field).match(/^allocations\.(\d+)\.(amount|invoice_id)$/);

                    if (!match) {
                        return;
                    }

                    const $row = $allocatedRows.eq(Number(match[1]));
                    const message = Array.isArray(messages) ? messages[0] : messages;
                    showRowError($row, message);
                });

                if (xhr.responseJSON.errors.allocations) {
                    $('#allocations-error')
                        .removeClass('hidden')
                        .text(xhr.responseJSON.errors.allocations[0]);
                }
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

function loadOpenInvoices(openInvoicesBase, partyId, allocations, availablePaise, emptyMessage, noUnpaidMessage) {
    if (!partyId) {
        return null;
    }

    $('#receipt-invoices-status').text('Loading unpaid invoices…');
    $('#party-outstanding').text(formatPaise(0));
    $('#party-advance').text(formatPaise(0));

    return $.get(`${openInvoicesBase}/${encodeURIComponent(partyId)}/open-invoices`)
        .done((response) => {
            $('#party-outstanding').text(formatPaise(response.outstanding_paise));
            $('#party-advance').text(formatPaise(response.advance_paise));
            $('#receipt-invoices-status').text(
                (response.invoices || []).length
                    ? emptyMessage.loaded
                    : emptyMessage.empty,
            );
            renderInvoiceRows(response.invoices || [], allocations, availablePaise, noUnpaidMessage);

            if (typeof emptyMessage.onLoaded === 'function') {
                emptyMessage.onLoaded();
            }
        })
        .fail((xhr) => {
            if (xhr.statusText === 'abort') {
                return;
            }

            $('#receipt-invoices-status').text('Unpaid invoices could not be loaded.');
            $('#receipt-invoice-rows').html('<tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">Unpaid invoices could not be loaded.</td></tr>');
            refreshFooter(availablePaise);
        });
}

function initCreatePage() {
    const $form = $('#receipt-form');

    if ($form.length === 0) {
        return;
    }

    const parties = readJsonScript('receipt-parties', []);
    const oldAllocations = readJsonScript('receipt-old-allocations', []);
    const openInvoicesBase = String($form.data('open-invoices-url') || '');
    const partyIdField = String($form.data('party-id-field') || 'customer_id');
    const amountField = String($form.data('amount-field') || 'amount_received');
    const noUnpaidMessage = String($form.data('no-unpaid-invoices') || 'This party has no unpaid invoices.');
    const availablePaise = amountPaise;
    let invoicesRequest = null;

    function renderPartyResults(query) {
        const needle = String(query || '').trim().toLowerCase();
        const matches = parties.filter((party) => {
            if (needle === '') {
                return true;
            }

            return String(party.name || '').toLowerCase().includes(needle)
                || String(party.email || '').toLowerCase().includes(needle);
        }).slice(0, 8);
        const $results = $('#party-search-results');

        if (matches.length === 0) {
            $results.html(`<li class="px-3 py-2 text-sm text-slate-500">${escapeHtml($form.data('no-matching-party'))}</li>`).removeClass('hidden');

            return;
        }

        $results.html(matches.map((party) => `
            <li>
                <button
                    type="button"
                    class="flex w-full flex-col px-3 py-2 text-left text-sm outline-none hover:bg-slate-50 focus:bg-slate-50"
                    data-party-id="${escapeHtml(party.id)}"
                    data-party-email="${escapeHtml(party.email)}"
                    data-party-name="${escapeHtml(party.name)}"
                >
                    <span class="font-medium text-slate-900">${escapeHtml(party.name)}</span>
                    <span class="text-xs text-slate-500">${escapeHtml(party.email || '')}</span>
                </button>
            </li>
        `).join('')).removeClass('hidden');
    }

    function resetPartyBalance() {
        $('#party-outstanding').text(formatPaise(0));
        $('#party-advance').text(formatPaise(0));
        $('#receipt-invoices-status').text(String($form.data('select-party-message') || 'Select a party to load unpaid invoices.'));
        $('#receipt-invoice-rows').html('<tr><td colspan="8" class="px-3 py-6 text-center text-slate-500">No invoices loaded.</td></tr>');
        refreshFooter(availablePaise);
    }

    function preselectInvoice() {
        const invoiceId = Number($form.data('preselect-invoice') || 0);

        if (!invoiceId || (oldAllocations || []).length > 0) {
            return;
        }

        const $row = $(`#receipt-invoice-rows [data-invoice-id="${invoiceId}"]`);

        if ($row.length === 0) {
            return;
        }

        const balance = Number($row.data('balance-paise')) || 0;
        const preselectAmount = String($form.data('preselect-amount') || '');

        if (!$('[data-receipt-amount]').val() && preselectAmount) {
            $('[data-receipt-amount]').val(preselectAmount);
        }

        setRowAmount($row, Math.min(balance, remainingPaise($row, availablePaise) || balance));
        syncAllocationInputs($row);
        refreshFooter(availablePaise);
        $form.removeData('preselect-invoice');
        $form.attr('data-preselect-invoice', '');
    }

    function loadPartyInvoices(partyId, allocations) {
        if (!partyId) {
            resetPartyBalance();

            return;
        }

        if (invoicesRequest) {
            invoicesRequest.abort();
        }

        invoicesRequest = loadOpenInvoices(
            openInvoicesBase,
            partyId,
            allocations,
            availablePaise,
            {
                loaded: String($form.data('loaded-message') || ''),
                empty: String($form.data('empty-invoices-message') || noUnpaidMessage),
                onLoaded: preselectInvoice,
            },
            noUnpaidMessage,
        );
    }

    function selectParty(id, name) {
        $('#party_id').val(id).trigger('change');
        $('#party_search').val(name);
        $('#party-search-results').addClass('hidden').empty();
        loadPartyInvoices(id, []);
    }

    $('#party_search').on('focus click', function () {
        renderPartyResults($(this).val());
    });

    $('#party_search').on('input', function () {
        $('#party_id').val('');
        renderPartyResults($(this).val());
        resetPartyBalance();
    });

    $('#party-search-results').on('click', '[data-party-id]', function () {
        selectParty($(this).data('party-id'), $(this).data('party-name'));
    });

    bindSearchResultsKeyboard(
        $('#party_search'),
        $('#party-search-results'),
        '[data-party-id]',
        () => renderPartyResults($('#party_search').val()),
        ($choice) => selectParty($choice.data('party-id'), $choice.data('party-name')),
    );

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-party-picker]').length) {
            return;
        }

        $('#party-search-results').addClass('hidden');
    });

    $('[data-receipt-amount]').on('input', () => refreshFooter(availablePaise));
    bindAllocationControls(availablePaise);
    submitAllocationForm(
        $form,
        availablePaise,
        String($form.data('overflow-message') || 'Allocated amount cannot exceed the receipt amount.'),
        () => {
            const errors = {};
            const received = rupeesToPaise($('[data-receipt-amount]').val());

            if (!$('#party_id').val()) {
                errors[partyIdField] = [String($form.data('select-party-error') || 'Select a party.')];
            }

            if (received === null || received === undefined || received <= 0) {
                errors[amountField] = [String($form.data('amount-error') || 'Enter the amount in rupees, with up to two decimal places.')];
            }

            return errors;
        },
    );

    const initialPartyId = $('#party_id').val();

    if (initialPartyId) {
        loadPartyInvoices(initialPartyId, oldAllocations);
    } else {
        refreshFooter(availablePaise);
    }
}

function initAllocatePage() {
    const $form = $('#receipt-allocate-form');

    if ($form.length === 0) {
        return;
    }

    const oldAllocations = readJsonScript('receipt-old-allocations', []);
    const openInvoicesBase = String($form.data('open-invoices-url') || '');
    const partyId = $form.data('party-id');
    const noUnpaidMessage = String($form.data('no-unpaid-invoices') || 'This party has no unpaid invoices.');
    const availablePaise = () => Number($form.data('available-paise')) || 0;

    bindAllocationControls(availablePaise);
    submitAllocationForm(
        $form,
        availablePaise,
        'Allocated amount cannot exceed the unallocated advance.',
        () => {
            if (allocatedPaise() <= 0) {
                return { allocations: ['Add at least one allocation.'] };
            }

            return {};
        },
    );

    loadOpenInvoices(
        openInvoicesBase,
        partyId,
        oldAllocations,
        availablePaise,
        {
            loaded: String($form.data('loaded-message') || ''),
            empty: noUnpaidMessage,
        },
        noUnpaidMessage,
    );
}

export function initReceiptPages() {
    initCreatePage();
    initAllocatePage();
}
