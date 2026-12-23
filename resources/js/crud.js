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

        $.ajax({
            url,
            method: 'DELETE',
            skipGlobalValidation: true,
        }).done((response) => {
            window.location = response.redirect;
        }).fail(() => {
            $button.prop('disabled', false).removeClass('opacity-60');
        });
    });
}
