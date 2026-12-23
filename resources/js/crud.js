function showModalError(selector, message) {
    const $error = $(selector);

    if (!message) {
        $error.addClass('hidden').text('');
        return;
    }

    $error.removeClass('hidden').text(message);
}

export function initCrudPages() {
    $(document).on('submit', 'form[data-ajax-form]', function (event) {
        event.preventDefault();

        const $form = $(this);
        const $button = $form.find('[type="submit"]');

        window.clearValidationErrors($form);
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

    $(document).on('click', '[data-delete-url]', function () {
        const $button = $(this);

        showModalError('#confirm-delete-error', '');
        $('#confirm-delete-message').text(`Delete ${$button.data('delete-name')}? It will be removed from the lists.`);
        $('#confirm-delete-button')
            .data('delete-url', $button.data('delete-url'))
            .prop('disabled', false)
            .removeClass('opacity-60');
    });

    $(document).on('click', '#confirm-delete-button', function () {
        const $button = $(this);
        const url = $button.data('delete-url');

        if (!url) {
            return;
        }

        $button.prop('disabled', true).addClass('opacity-60');
        showModalError('#confirm-delete-error', '');

        $.ajax({
            url,
            method: 'DELETE',
            skipGlobalValidation: true,
        }).done((response) => {
            window.location = response.redirect;
        }).fail((xhr) => {
            $button.prop('disabled', false).removeClass('opacity-60');
            showModalError('#confirm-delete-error', xhr.responseJSON?.message || 'This record could not be deleted.');
        });
    });

    $(document).on('click', '[data-confirm-url]', function () {
        const $button = $(this);

        showModalError('#confirm-action-error', '');
        $('#confirm-action-message').text($button.data('confirm-message') || 'Continue with this action?');
        $('#confirm-action-button')
            .data('confirm-url', $button.data('confirm-url'))
            .text($button.data('confirm-label') || 'Confirm')
            .prop('disabled', false)
            .removeClass('opacity-60');
    });

    $(document).on('click', '#confirm-action-button', function () {
        const $button = $(this);
        const url = $button.data('confirm-url');

        if (!url) {
            return;
        }

        $button.prop('disabled', true).addClass('opacity-60');
        showModalError('#confirm-action-error', '');

        $.ajax({
            url,
            method: 'POST',
            skipGlobalValidation: true,
        }).done((response) => {
            window.location = response.redirect;
        }).fail((xhr) => {
            $button.prop('disabled', false).removeClass('opacity-60');
            showModalError('#confirm-action-error', xhr.responseJSON?.message || 'This action could not be completed.');
        });
    });

    $(document).on('change', '[data-membership-toggle]', function () {
        const $toggle = $(this);
        const companyId = $toggle.data('company-id');

        if (! $toggle.is(':checked') && $toggle.data('last-admin')) {
            $toggle.prop('checked', true);
            window.alert(`${$toggle.data('company-name')} must keep at least one admin.`);
            return;
        }

        const enabled = $toggle.is(':checked');
        const lastAdmin = Boolean($toggle.data('last-admin'));

        $(`[data-membership-company="${companyId}"]`).prop('disabled', !enabled);
        $(`[data-membership-role="${companyId}"]`).prop('disabled', !enabled || lastAdmin);
        $(`[data-membership-role-lock="${companyId}"]`).prop('disabled', !enabled);
    });
}
