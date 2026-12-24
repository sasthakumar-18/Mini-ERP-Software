export function formatPaise(paise) {
    const amount = Number.parseInt(paise, 10) || 0;
    const sign = amount < 0 ? '-' : '';
    const absolute = Math.abs(amount);
    const rupees = Math.floor(absolute / 100);
    const remainder = String(absolute % 100).padStart(2, '0');

    return `${sign}₹${rupees.toLocaleString('en-IN')}.${remainder}`;
}

export function rupeesToPaise(value) {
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

export function paiseToRupeeInput(paise) {
    const amount = Number.parseInt(paise, 10) || 0;
    const sign = amount < 0 ? '-' : '';
    const absolute = Math.abs(amount);

    return `${sign}${Math.floor(absolute / 100)}.${String(absolute % 100).padStart(2, '0')}`;
}

export function taxPercentToHundredths(taxPercent) {
    const normalized = String(taxPercent ?? '0').trim();

    if (normalized === '') {
        return 0;
    }

    const [whole, fraction = ''] = normalized.split('.');

    return (Number.parseInt(whole, 10) * 100) + Number.parseInt(fraction.padEnd(2, '0').slice(0, 2), 10);
}

export function roundTax(lineSubtotalPaise, taxPercent) {
    const hundredths = taxPercentToHundredths(taxPercent);

    return Math.floor(((lineSubtotalPaise * hundredths) + 5000) / 10000);
}

export function roundToNearestRupee(amountPaise) {
    const remainder = amountPaise % 100;

    if (remainder >= 50) {
        return amountPaise + (100 - remainder);
    }

    return amountPaise - remainder;
}

export function escapeHtml(value) {
    return $('<div>').text(value ?? '').html();
}

export function moveSearchResult($results, selector, delta) {
    const $items = $results.find(selector);

    if (!$items.length) {
        return $();
    }

    let index = $items.index($items.filter('.bg-slate-100'));

    if (index < 0) {
        index = delta > 0 ? 0 : $items.length - 1;
    } else {
        index += delta;
    }

    if (index < 0) {
        index = $items.length - 1;
    }

    if (index >= $items.length) {
        index = 0;
    }

    $items.removeClass('bg-slate-100');
    const $next = $items.eq(index).addClass('bg-slate-100');
    $next.get(0)?.scrollIntoView({ block: 'nearest' });

    return $next;
}

export function bindSearchResultsKeyboard($input, $results, selector, onOpen, onSelect) {
    $input.on('keydown', function (event) {
        if (event.key === 'Escape') {
            $results.addClass('hidden');
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();

            if ($results.hasClass('hidden')) {
                onOpen();
            }

            moveSearchResult($results, selector, event.key === 'ArrowDown' ? 1 : -1);
            return;
        }

        if (event.key !== 'Enter') {
            return;
        }

        const $active = $results.find(`${selector}.bg-slate-100`).first();
        const $choice = $active.length ? $active : $results.find(selector).first();

        if (!$choice.length || $results.hasClass('hidden')) {
            return;
        }

        event.preventDefault();
        onSelect($choice);
    });
}

function readJson(id) {
    const raw = document.getElementById(id)?.textContent || '[]';

    try {
        return JSON.parse(raw);
    } catch {
        return [];
    }
}

export function initLineItems(options) {
    const $form = $(options.form);
    const $rows = $('#invoice-rows');
    const template = document.querySelector('#invoice-row-template');
    const rateSource = options.rateSource || 'price';
    const rateField = options.rateField || 'unit_price';
    const quantityLimit = options.quantityLimit || 'none';
    const quantityMin = Number(options.quantityMin ?? 1);
    const canEditRate = Boolean(options.canEditRate);
    const lockProducts = Boolean(options.lockProducts);
    const mergeDuplicates = options.mergeDuplicates !== false && !lockProducts;
    const productsJsonId = options.productsJsonId || 'invoice-products';
    let draggedRow = null;

    if ($form.length === 0 || $rows.length === 0) {
        return null;
    }

    function products() {
        return readJson(productsJsonId);
    }

    function productById(productId) {
        return products().find((product) => Number(product.id) === Number(productId)) || null;
    }

    function productRatePaise(product) {
        if (!product) {
            return 0;
        }

        if (rateSource === 'cost') {
            return Number(product.unit_cost_paise ?? 0);
        }

        return Number(product.unit_price_paise ?? 0);
    }

    function quantityLimitFor($row, product) {
        if (quantityLimit === 'sold' || quantityLimit === 'purchased') {
            return Number($row.find('.js-available-qty').data('stock') || product?.remaining_quantity || 0);
        }

        if (quantityLimit === 'stock') {
            return Number(product?.stock_on_hand ?? $row.find('.js-available-qty').data('stock') ?? 0);
        }

        return null;
    }

    function readRows() {
        return $form.find('[data-row]').map(function () {
            const productId = Number($(this).find('.js-product').val());
            const quantity = Number($(this).find('.js-quantity').val());
            const unitPricePaise = rupeesToPaise($(this).find('.js-rate').val());

            return {
                row: this,
                productId,
                quantity,
                unitPricePaise,
                invoiceItemId: Number($(this).find('.js-invoice-item').val()) || null,
            };
        }).get();
    }

    function completeRows(rows = readRows()) {
        return rows.filter((row) => row.productId > 0 && row.quantity >= Math.max(1, quantityMin === 0 ? 1 : quantityMin));
    }

    function addRow() {
        if (!template) {
            return $();
        }

        $rows.append(template.content.cloneNode(true));
        reindexRows();
        updateTotalQty();

        return $rows.find('[data-row]').last();
    }

    function reindexRows() {
        $rows.find('[data-row]').each(function (index) {
            $(this).find('.js-serial').text(String(index + 1));
            $(this).find('.js-product').attr('name', `items[${index}][product_id]`);
            $(this).find('.js-quantity').attr('name', `items[${index}][quantity]`);

            if (canEditRate) {
                $(this).find('.js-rate').attr('name', `items[${index}][${rateField}]`);
            }

            const invoiceItemField = options.invoiceItemField;

            if (invoiceItemField) {
                $(this).find('.js-invoice-item').attr('name', `items[${index}][${invoiceItemField}]`);
            }
        });
    }

    function updateTotalQty() {
        const total = completeRows().reduce((sum, row) => sum + row.quantity, 0);
        $('#total-qty').text(total.toFixed(2));
    }

    function syncAvailableQty($row) {
        const product = productById($row.find('.js-product').val());
        const limit = quantityLimitFor($row, product);
        const stock = limit === null
            ? Number(product?.stock_on_hand ?? $row.find('.js-available-qty').data('stock') ?? 0)
            : limit;
        const quantity = Number($row.find('.js-quantity').val()) || 0;
        const exceeds = Boolean($row.find('.js-product').val()) && limit !== null && quantity > limit;

        $row.find('.js-available-qty')
            .val(String(stock))
            .toggleClass('text-red-600', Boolean(exceeds))
            .toggleClass('border-red-500', Boolean(exceeds))
            .toggleClass('text-slate-700', !exceeds)
            .toggleClass('border-slate-200', !exceeds);
    }

    function syncLiveLine($row) {
        const product = productById($row.find('.js-product').val());
        const quantity = Number($row.find('.js-quantity').val());
        const unitPricePaise = rupeesToPaise($row.find('.js-rate').val());
        const minQuantity = quantityMin;

        syncAvailableQty($row);

        if (!product || quantity < Math.max(minQuantity, 1) || !Number.isInteger(unitPricePaise)) {
            $row.find('.js-tax-percent').text(product ? `${product.tax_percent}%` : '—');
            $row.find('.js-tax-amount').text('—');
            $row.find('.js-line-total').text('—');

            return;
        }

        const lineSubtotal = quantity * unitPricePaise;
        const lineTax = roundTax(lineSubtotal, product.tax_percent);

        $row.find('.js-tax-percent').text(`${product.tax_percent}%`);
        $row.find('.js-tax-amount').text(formatPaise(lineTax));
        $row.find('.js-line-total').text(formatPaise(lineSubtotal + lineTax));
    }

    function fillProductRow($row, product, quantity) {
        $row.find('.js-product').val(String(product.id)).trigger('change');
        $row.find('.js-product-search').val(product.name);
        $row.find('.js-product-code').val(product.code || '');
        $row.find('.js-available-qty').data(
            'stock',
            quantityLimit === 'sold' || quantityLimit === 'purchased'
                ? Number(product.remaining_quantity) || 0
                : Number(product.stock_on_hand) || 0,
        );
        $row.find('.js-quantity').val(quantity);

        if (product.invoice_item_id) {
            $row.find('.js-invoice-item').val(String(product.invoice_item_id));
        }

        if (rateSource === 'cost' && (product.unit_cost_paise === undefined || product.unit_cost_paise === null)) {
            if (!$row.find('.js-rate').val()) {
                $row.find('.js-rate').val('0.00');
            }
        } else {
            $row.find('.js-rate').val(paiseToRupeeInput(productRatePaise(product)));
        }

        $row.find('.js-rate').prop('readonly', !canEditRate);
        $row.find('.js-product-results').addClass('hidden').empty();
        syncLiveLine($row);
    }

    function clearProductRow($row) {
        $row.find('.js-product').val('').trigger('change');
        $row.find('.js-product-search').val('');
        $row.find('.js-product-code').val('');
        $row.find('.js-available-qty').data('stock', 0);
        $row.find('.js-quantity').val(quantityMin === 0 ? 0 : 1);
        $row.find('.js-rate').val('0.00').prop('readonly', !canEditRate);
        $row.find('.js-product-results').addClass('hidden').empty();
        syncLiveLine($row);
    }

    function mergeDuplicateProduct($row) {
        if (!mergeDuplicates) {
            return $row;
        }

        const productId = Number($row.find('.js-product').val());

        if (productId < 1) {
            return $row;
        }

        const $existing = $rows.find('[data-row]').filter(function () {
            return this !== $row.get(0) && Number($(this).find('.js-product').val()) === productId;
        }).first();

        if ($existing.length === 0) {
            return $row;
        }

        const mergedQty = (Number($existing.find('.js-quantity').val()) || 0) + (Number($row.find('.js-quantity').val()) || 0);
        $existing.find('.js-quantity').val(Math.max(quantityMin === 0 ? 0 : 1, mergedQty));
        syncLiveLine($existing);

        if ($rows.find('[data-row]').length === 1) {
            clearProductRow($row);
        } else {
            $row.remove();
        }

        reindexRows();
        updateTotalQty();

        return $existing;
    }

    function renderProductResults($row, query) {
        if (lockProducts) {
            return;
        }

        const needle = String(query || '').trim().toLowerCase();
        const matches = products().filter((product) => {
            if (needle === '') {
                return true;
            }

            return String(product.name || '').toLowerCase().includes(needle)
                || String(product.code || '').toLowerCase().includes(needle);
        }).slice(0, 8);
        const $results = $row.find('.js-product-results');

        if (matches.length === 0) {
            $results.html('<li class="px-3 py-2 text-sm text-slate-500">No matching products.</li>').removeClass('hidden');
            positionProductResults($row);

            return;
        }

        $results.html(matches.map((product) => `
            <li>
                <button
                    type="button"
                    class="flex w-full flex-col px-3 py-2 text-left text-sm outline-none hover:bg-slate-50 focus:bg-slate-50"
                    data-product-id="${escapeHtml(product.id)}"
                >
                    <span class="font-medium text-slate-900">${escapeHtml(product.name)}</span>
                    <span class="text-xs text-slate-500">${escapeHtml(product.code)}</span>
                </button>
            </li>
        `).join('')).removeClass('hidden');
        positionProductResults($row);
    }

    function positionProductResults($row) {
        const $results = $row.find('.js-product-results');
        const input = $row.find('.js-product-search').get(0);

        if (!input || $results.hasClass('hidden')) {
            return;
        }

        const rect = input.getBoundingClientRect();
        const gap = 4;
        const preferredHeight = 192;
        const spaceBelow = window.innerHeight - rect.bottom - gap - 8;
        const spaceAbove = rect.top - gap - 8;
        const openUpward = spaceBelow < 120 && spaceAbove > spaceBelow;
        const maxHeight = Math.max(96, Math.min(preferredHeight, openUpward ? spaceAbove : spaceBelow));

        $results.css({
            left: `${rect.left}px`,
            width: `${rect.width}px`,
            top: openUpward ? 'auto' : `${rect.bottom + gap}px`,
            bottom: openUpward ? `${window.innerHeight - rect.top + gap}px` : 'auto',
            maxHeight: `${maxHeight}px`,
        });
    }

    function repositionOpenProductResults() {
        $rows.find('[data-row]').each(function () {
            positionProductResults($(this));
        });
    }

    function notifyChange() {
        updateTotalQty();

        if (typeof options.onChange === 'function') {
            options.onChange(api);
        }
    }

    function selectProduct($row, productId) {
        const product = productById(productId);

        if (!product) {
            return;
        }

        fillProductRow($row, product, Number($row.find('.js-quantity').val()) || 1);
        const $target = mergeDuplicateProduct($row);
        notifyChange();
        $target.find('.js-quantity').trigger('focus');
    }

    function calculateTotals() {
        let subtotal = 0;
        let tax = 0;

        completeRows().forEach((row) => {
            const product = productById(row.productId);

            if (!product || !Number.isInteger(row.unitPricePaise)) {
                return;
            }

            const lineSubtotal = row.quantity * row.unitPricePaise;
            subtotal += lineSubtotal;
            tax += roundTax(lineSubtotal, product.tax_percent);
        });

        const unrounded = subtotal + tax;
        const grandTotal = roundToNearestRupee(unrounded);

        return {
            subtotal_paise: subtotal,
            tax_paise: tax,
            round_off_paise: grandTotal - unrounded,
            grand_total_paise: grandTotal,
        };
    }

    function applyLiveTotals() {
        if (String($form.data('live-totals')) !== '1') {
            return;
        }

        const totals = calculateTotals();
        $('#subtotal').text(formatPaise(totals.subtotal_paise));
        $('#tax').text(formatPaise(totals.tax_paise));
        $('#round-off').text(formatPaise(totals.round_off_paise));
        $('#grand-total').text(formatPaise(totals.grand_total_paise));
    }

    $rows.on('click', '.js-remove', function () {
        if (lockProducts) {
            return;
        }

        const $row = $(this).closest('[data-row]');

        if ($rows.find('[data-row]').length === 1) {
            clearProductRow($row);
        } else {
            $row.remove();
        }

        reindexRows();
        notifyChange();
        applyLiveTotals();
    });

    $rows.on('focus click input', '.js-product-search', function () {
        renderProductResults($(this).closest('[data-row]'), $(this).val());
    });

    $rows.on('click', '[data-product-id]', function () {
        selectProduct($(this).closest('[data-row]'), $(this).data('product-id'));
        applyLiveTotals();
    });

    $rows.on('keydown', '.js-product-search', function (event) {
        if (lockProducts) {
            return;
        }

        const $input = $(this);
        const $row = $input.closest('[data-row]');
        const $results = $row.find('.js-product-results');

        if (event.key === 'Escape') {
            $results.addClass('hidden');
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();

            if ($results.hasClass('hidden')) {
                renderProductResults($row, $input.val());
            }

            moveSearchResult($results, '[data-product-id]', event.key === 'ArrowDown' ? 1 : -1);
            return;
        }

        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();
        const $active = $results.find('[data-product-id].bg-slate-100').first();
        const $choice = $active.length ? $active : $results.find('[data-product-id]').first();

        if ($choice.length) {
            selectProduct($row, $choice.data('product-id'));
            applyLiveTotals();
        }
    });

    $rows.on('change input', '.js-quantity, .js-rate', function () {
        const $row = $(this).closest('[data-row]');
        syncLiveLine($row);
        notifyChange();
        applyLiveTotals();
    });

    $rows.on('keydown', '.js-quantity, .js-rate', function (event) {
        if (event.key !== 'Enter') {
            return;
        }

        event.preventDefault();

        const $row = $(this).closest('[data-row]');
        const isLastRow = $row.is($rows.find('[data-row]').last());

        if (!isLastRow) {
            $row.next('[data-row]').find(lockProducts ? '.js-quantity' : '.js-product-search').trigger('focus');

            return;
        }

        if (lockProducts) {
            return;
        }

        const $newRow = addRow();
        $newRow.find('.js-product-search').trigger('focus');
    });

    $rows.on('dragstart', '.js-drag', function (event) {
        draggedRow = $(this).closest('[data-row]').get(0);
        event.originalEvent.dataTransfer?.setData('text/plain', 'row');

        if (event.originalEvent.dataTransfer) {
            event.originalEvent.dataTransfer.effectAllowed = 'move';
        }
    });

    $rows.on('dragover', '[data-row]', function (event) {
        event.preventDefault();
        event.originalEvent.dataTransfer.dropEffect = 'move';
    });

    $rows.on('drop', '[data-row]', function (event) {
        event.preventDefault();

        if (!draggedRow || draggedRow === this) {
            return;
        }

        if ($(draggedRow).index() < $(this).index()) {
            $(this).after(draggedRow);
        } else {
            $(this).before(draggedRow);
        }

        draggedRow = null;
        reindexRows();
    });

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-product-picker]').length) {
            return;
        }

        $rows.find('.js-product-results').addClass('hidden');
    });

    $(window).on('resize scroll', repositionOpenProductResults);
    $('#app-content').on('scroll', repositionOpenProductResults);
    $rows.closest('.overflow-x-auto').on('scroll', repositionOpenProductResults);

    $('#add-line-item').on('click', function () {
        const $row = addRow();
        $row.find('.js-product-search').trigger('focus');
    });

    if ($rows.find('[data-row]').length === 0 && !lockProducts) {
        addRow();
    }

    $rows.find('[data-row]').each(function () {
        const $row = $(this);
        const product = productById($row.find('.js-product').val());

        if (product) {
            $row.find('.js-available-qty').data(
                'stock',
                quantityLimit === 'sold' || quantityLimit === 'purchased'
                    ? Number(product.remaining_quantity) || Number($row.find('.js-available-qty').val()) || 0
                    : Number(product.stock_on_hand) || 0,
            );
        }

        syncLiveLine($row);
    });

    reindexRows();
    updateTotalQty();
    applyLiveTotals();

    const api = {
        addRow,
        readRows,
        completeRows,
        reindexRows,
        updateTotalQty,
        syncLiveLine,
        syncAvailableQty,
        productById,
        calculateTotals,
        applyLiveTotals,
        $rows,
    };

    return api;
}
