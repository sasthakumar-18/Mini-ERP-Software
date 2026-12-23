const SEARCH_DEBOUNCE_MS = 400;

let appliedDrawerValues = {};

function toolbarRoot() {
    return $('[data-list-toolbar]').first();
}

function drawer() {
    return $('[data-filter-drawer]').first();
}

function pad(value) {
    return String(value).padStart(2, '0');
}

function formatDate(date) {
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function displayDate(isoDate) {
    const [year, month, day] = String(isoDate).split('-');

    return `${day}/${month}/${year}`;
}

function startOfWeek(date) {
    const copy = new Date(date);
    const day = copy.getDay();
    const diff = day === 0 ? -6 : 1 - day;
    copy.setDate(copy.getDate() + diff);

    return copy;
}

function endOfWeek(date) {
    const start = startOfWeek(date);
    const end = new Date(start);
    end.setDate(start.getDate() + 6);

    return end;
}

function datesForPreset(preset) {
    const now = new Date();

    if (preset === 'all') {
        return ['', ''];
    }

    if (preset === 'today') {
        const today = formatDate(now);

        return [today, today];
    }

    if (preset === 'this_week') {
        return [formatDate(startOfWeek(now)), formatDate(endOfWeek(now))];
    }

    if (preset === 'previous_month') {
        const start = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        const end = new Date(now.getFullYear(), now.getMonth(), 0);

        return [formatDate(start), formatDate(end)];
    }

    const start = new Date(now.getFullYear(), now.getMonth(), 1);
    const end = new Date(now.getFullYear(), now.getMonth() + 1, 0);

    return [formatDate(start), formatDate(end)];
}

function presetLabel(preset) {
    return {
        all: 'All dates',
        today: 'Today',
        this_week: 'This Week',
        this_month: 'This Month',
        previous_month: 'Previous Month',
        custom: 'Custom',
    }[preset] || 'This Month';
}

function fieldValue($field) {
    return String($field.val() || '').trim();
}

function snapshotDrawerValues() {
    const values = {};

    drawer().find('[data-list-filter]').each(function () {
        const name = $(this).attr('name');

        if (name) {
            values[name] = fieldValue($(this));
        }
    });

    appliedDrawerValues = values;
}

function restoreDrawerValues() {
    drawer().find('[data-list-filter]').each(function () {
        const name = $(this).attr('name');

        if (name && Object.prototype.hasOwnProperty.call(appliedDrawerValues, name)) {
            $(this).val(appliedDrawerValues[name]);
        }
    });
}

function collectParams() {
    const params = new URLSearchParams();

    $('[data-list-toolbar] [data-list-filter], [data-filter-drawer] [data-list-filter], [data-list-results] [data-list-filter]').each(function () {
        const $field = $(this);
        const name = $field.attr('name');
        const value = fieldValue($field);

        if (!name) {
            return;
        }

        if (value === '' && !['range', 'from_date', 'to_date'].includes(name)) {
            return;
        }

        if (value !== '') {
            params.set(name, value);
        }
    });

    return params;
}

function updateFilterBadge() {
    let count = 0;

    drawer().find('[data-filter-group]').each(function () {
        const hasValue = $(this).find('[data-list-filter]').toArray().some((field) => fieldValue($(field)) !== '');

        if (hasValue) {
            count += 1;
        }
    });

    const $badge = $('[data-filter-count]');

    if (!$badge.length) {
        return;
    }

    $badge.text(String(count));
    $badge.toggleClass('hidden', count === 0);
    $badge.toggleClass('flex', count > 0);
}

function updateSearchClear() {
    const hasValue = fieldValue($('[data-list-search]')) !== '';

    $('[data-list-search-clear]').toggleClass('hidden', !hasValue);
}

function updateExportLink(params) {
    const $export = $('[data-list-export]');
    const exportUrl = toolbarRoot().data('list-export-url');

    if (!$export.length || !exportUrl) {
        return;
    }

    const query = params.toString();
    $export.attr('href', query ? `${exportUrl.split('?')[0]}?${query}` : exportUrl.split('?')[0]);
}

function updateDateDisplay() {
    const preset = String($('[data-date-range-preset]').val() || 'this_month');
    const fromDate = String($('[data-date-range-from]').val() || '');
    const toDate = String($('[data-date-range-to]').val() || '');

    $('[data-date-range-label]').text(presetLabel(preset));
    $('[data-date-range-display]').text(
        fromDate && toDate ? `${displayDate(fromDate)} - ${displayDate(toDate)}` : 'All dates',
    );
    $('[data-date-range-custom-from]').val(fromDate);
    $('[data-date-range-custom-to]').val(toDate);
    $('[data-date-range-option]').each(function () {
        const isActive = $(this).data('date-range-option') === preset;
        $(this).toggleClass('bg-teal-50 text-teal-800', isActive);
        $(this).toggleClass('text-slate-700 hover:bg-slate-50', !isActive);
    });
    $('[data-date-range-custom]').toggleClass('hidden', preset !== 'custom').toggleClass('grid', preset === 'custom');
}

function closeDateMenu(restoreFocus) {
    const wasOpen = ! $('[data-date-range-menu]').hasClass('hidden');

    $('[data-date-range-menu]').addClass('hidden');
    $('[data-date-range-toggle]').attr('aria-expanded', 'false');

    if (restoreFocus && wasOpen) {
        $('[data-date-range-toggle]').trigger('focus');
    }
}

function openDrawer() {
    snapshotDrawerValues();
    const $drawer = drawer();

    $drawer.data('filter-opener', document.activeElement);
    $drawer.removeClass('hidden').attr('aria-hidden', 'false');
    $drawer.find('select, input, button').filter(':visible').first().trigger('focus');
}

function closeDrawer(restore) {
    const $drawer = drawer();
    const wasOpen = ! $drawer.hasClass('hidden');
    const opener = $drawer.data('filter-opener');

    if (restore) {
        restoreDrawerValues();
    }

    $drawer.addClass('hidden').attr('aria-hidden', 'true');

    if (wasOpen && opener) {
        $(opener).trigger('focus');
    }
}

function syncUrl(params) {
    const query = params.toString();
    const nextUrl = query ? `${window.location.pathname}?${query}` : window.location.pathname;

    window.history.pushState({}, '', nextUrl);
}

function setListLoading(isLoading) {
    const $results = $('[data-list-results]');
    let $loading = $('[data-list-loading]');

    if (!$results.length) {
        return;
    }

    if (!$loading.length) {
        $loading = $('<p>', {
            class: 'text-sm text-slate-500',
            'data-list-loading': '1',
            text: 'Loading…',
        });
        $results.before($loading);
    }

    $loading.toggleClass('hidden', !isLoading);
    $results.attr('aria-busy', isLoading ? 'true' : 'false').toggleClass('opacity-60', isLoading);
}

function reloadResults(params) {
    const $results = $('[data-list-results]');
    const action = toolbarRoot().data('list-action');

    if (!$results.length || !action) {
        return;
    }

    setListLoading(true);

    $.ajax({
        url: action,
        method: 'GET',
        data: params.toString(),
        dataType: 'html',
        skipGlobalValidation: true,
        headers: {
            Accept: 'application/json',
            'X-List-Partial': '1',
        },
    }).done((html) => {
        $results.replaceWith(html);
    }).fail((xhr) => {
        if (xhr.status === 422 && xhr.responseJSON?.errors) {
            window.showValidationErrors(xhr.responseJSON.errors);
        }
    }).always(() => {
        setListLoading(false);
    });
}

function applyFilters() {
    const params = collectParams();

    snapshotDrawerValues();
    updateFilterBadge();
    updateSearchClear();
    updateExportLink(params);
    syncUrl(params);
    reloadResults(params);
}

function applyPreset(preset) {
    $('[data-date-range-preset]').val(preset);

    if (preset !== 'custom') {
        const [fromDate, toDate] = datesForPreset(preset);
        $('[data-date-range-from]').val(fromDate);
        $('[data-date-range-to]').val(toDate);
        updateDateDisplay();
        closeDateMenu();
        applyFilters();
        return;
    }

    updateDateDisplay();
}

export function initListToolbar() {
    if (!toolbarRoot().length) {
        return;
    }

    snapshotDrawerValues();
    updateDateDisplay();
    updateSearchClear();
    updateFilterBadge();

    if (!window.location.search) {
        const params = collectParams();
        syncUrl(params);
        updateExportLink(params);
    }

    let searchTimer = null;

    $(document).on('input', '[data-list-search]', function () {
        updateSearchClear();
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => {
            applyFilters();
        }, SEARCH_DEBOUNCE_MS);
    });

    $(document).on('click', '[data-list-search-clear]', function () {
        $('[data-list-search]').val('');
        applyFilters();
    });

    $(document).on('click', '[data-list-reset]', function () {
        window.location = toolbarRoot().data('list-reset-url');
    });

    $(document).on('click', '[data-date-range-toggle]', function (event) {
        event.stopPropagation();
        const $menu = $('[data-date-range-menu]');
        const willOpen = $menu.hasClass('hidden');

        $menu.toggleClass('hidden', !willOpen);
        $(this).attr('aria-expanded', willOpen ? 'true' : 'false');

        if (willOpen) {
            $menu.find('[data-date-range-option]').first().trigger('focus');
        }
    });

    $(document).on('keydown', '[data-date-range-toggle]', function (event) {
        if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
            return;
        }

        event.preventDefault();
        const $menu = $('[data-date-range-menu]');
        $menu.removeClass('hidden');
        $(this).attr('aria-expanded', 'true');
        const $options = $menu.find('[data-date-range-option]');
        (event.key === 'ArrowUp' ? $options.last() : $options.first()).trigger('focus');
    });

    $(document).on('keydown', '[data-date-range-menu]', function (event) {
        const $options = $(this).find('[data-date-range-option]');
        const index = $options.index(document.activeElement);

        if (event.key === 'Escape') {
            event.preventDefault();
            closeDateMenu(true);
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            $options.eq((index + 1) % $options.length).trigger('focus');
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            $options.eq((index - 1 + $options.length) % $options.length).trigger('focus');
        }
    });

    $(document).on('click', '[data-date-range-option]', function () {
        applyPreset(String($(this).data('date-range-option')));
    });

    $(document).on('click', '[data-date-range-custom-apply]', function () {
        const fromDate = String($('[data-date-range-custom-from]').val() || '');
        const toDate = String($('[data-date-range-custom-to]').val() || '');

        $('[data-date-range-preset]').val('custom');
        $('[data-date-range-from]').val(fromDate);
        $('[data-date-range-to]').val(toDate);
        updateDateDisplay();
        closeDateMenu();
        applyFilters();
    });

    $(document).on('click', '[data-filter-drawer-open]', function () {
        openDrawer();
    });

    $(document).on('click', '[data-filter-drawer-close]', function () {
        closeDrawer(true);
    });

    $(document).on('click', '[data-filter-drawer-apply]', function () {
        closeDrawer(false);
        applyFilters();
    });

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-date-range]').length) {
            return;
        }

        closeDateMenu();
    });

    $(document).on('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        closeDateMenu(true);
        closeDrawer(true);
    });

    $(document).on('click', '[data-list-results] [data-list-link]', function (event) {
        const href = $(this).attr('href');

        if (!href) {
            return;
        }

        event.preventDefault();

        const url = new URL(href, window.location.origin);
        const params = collectParams();

        ['page', 'sort', 'direction', 'per_page'].forEach((key) => {
            if (url.searchParams.has(key)) {
                params.set(key, url.searchParams.get(key));
            }
        });

        if (url.searchParams.has('sort')) {
            params.delete('page');
        }

        syncUrl(params);
        updateExportLink(params);
        reloadResults(params);
    });

    $(document).on('change', '[data-list-per-page]', function () {
        applyFilters();
    });

    window.addEventListener('popstate', function () {
        window.location.reload();
    });
}
