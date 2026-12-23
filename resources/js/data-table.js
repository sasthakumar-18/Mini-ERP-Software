function tableRoot($element) {
    return $element.closest('[data-data-table]');
}

function selectedIds($table) {
    return $table.find('[data-row-select]:checked').map(function () {
        return $(this).val();
    }).get();
}

function updateBulkBar($table) {
    const ids = selectedIds($table);
    const $bar = $table.find('[data-bulk-bar]');
    const $rows = $table.find('[data-row-select]');
    const $checked = $table.find('[data-row-select]:checked');

    $table.find('[data-select-all]').prop('checked', $rows.length > 0 && $checked.length === $rows.length);
    $bar.find('[data-bulk-count]').text(`${ids.length} selected`);
    $bar.toggleClass('hidden', ids.length === 0);
    $bar.toggleClass('flex', ids.length > 0);

    const exportUrl = $table.data('export-selected-url');

    if (!exportUrl || ids.length === 0) {
        return;
    }

    const url = new URL(exportUrl, window.location.origin);
    const current = new URLSearchParams(window.location.search);

    current.forEach((value, key) => {
        if (key !== 'ids[]' && key !== 'ids') {
            url.searchParams.append(key, value);
        }
    });

    ids.forEach((id) => {
        url.searchParams.append('ids[]', id);
    });

    $bar.find('[data-bulk-export]').attr('href', url.toString());
}

export function initDataTable() {
    $(document).on('change', '[data-select-all]', function () {
        const $table = tableRoot($(this));
        const checked = $(this).prop('checked');

        $table.find('[data-row-select]').prop('checked', checked);
        updateBulkBar($table);
    });

    $(document).on('change', '[data-row-select]', function () {
        updateBulkBar(tableRoot($(this)));
    });
}
