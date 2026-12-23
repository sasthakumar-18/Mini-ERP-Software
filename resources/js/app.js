import $ from 'jquery';
import { initSalesInvoice } from './sales-invoice';
import { initSalesInvoicePages } from './sales-invoices';
import { initCrudPages } from './crud';
import { initDebitNotePages } from './debit-notes';
import { initCreditNotePages } from './credit-notes';
import { initDashboard } from './dashboard';

window.$ = window.jQuery = $;

function csrfToken() {
    return $('meta[name="csrf-token"]').attr('content');
}

function fieldNameToInputName(field) {
    const parts = String(field).split('.');

    return parts[0] + parts.slice(1).map((part) => `[${part}]`).join('');
}

function clearValidationErrors(form) {
    const $scope = form ? $(form) : $(document);

    $scope.find('[data-error-for]').remove();
    $scope.find('.border-red-500').removeClass('border-red-500');
}

function showValidationErrors(errors, form) {
    const $scope = form ? $(form) : $(document);

    clearValidationErrors($scope);

    Object.entries(errors || {}).forEach(([field, messages]) => {
        const message = Array.isArray(messages) ? messages[0] : messages;
        const inputName = fieldNameToInputName(field);
        const $field = $scope.find(`[name="${inputName}"], [name="${field}"]`).first();
        const $error = $('<p>', {
            class: 'text-sm text-red-600',
            'data-error-for': field,
            text: message,
        });

        if ($field.length) {
            $field.addClass('border-red-500');

            const $wrapper = $field.closest('[data-field]');

            if ($wrapper.length) {
                $wrapper.append($error);
            } else {
                $field.after($error);
            }

            return;
        }

        $scope.prepend($error);
    });
}

window.clearValidationErrors = clearValidationErrors;
window.showValidationErrors = showValidationErrors;

$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': csrfToken(),
        'X-Requested-With': 'XMLHttpRequest',
        Accept: 'application/json',
    },
});

$(document).ajaxError(function (_event, xhr, settings) {
    if (settings.skipGlobalValidation) {
        return;
    }

    if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
        showValidationErrors(xhr.responseJSON.errors);
    }
});

function openSidebar() {
    $('#app-sidebar').removeClass('-translate-x-full');
    $('#sidebar-backdrop').removeClass('hidden');
}

function closeSidebar() {
    $('#app-sidebar').addClass('-translate-x-full');
    $('#sidebar-backdrop').addClass('hidden');
}

function openModal(name) {
    const $modal = $(`#${name}`);

    $modal.removeClass('hidden').addClass('flex').attr('aria-hidden', 'false');
}

function closeModal($modal) {
    $modal.addClass('hidden').removeClass('flex').attr('aria-hidden', 'true');
}

$(function () {
    $('#sidebar-toggle').on('click', openSidebar);
    $('#sidebar-backdrop').on('click', closeSidebar);

    $(document).on('click', '[data-modal-open]', function () {
        openModal($(this).data('modal-open'));
    });

    $(document).on('click', '[data-modal-close]', function () {
        closeModal($(this).closest('[data-modal]'));
    });

    $('#demo-validate').on('click', function () {
        showValidationErrors({
            customer_email: ['The customer email field is required.'],
            payment_method: ['The payment method field is required.'],
        }, '#demo-form');
    });

    initSalesInvoice();
    initSalesInvoicePages();
    initCrudPages();
    initDebitNotePages();
    initCreditNotePages();
    initDashboard();
});
