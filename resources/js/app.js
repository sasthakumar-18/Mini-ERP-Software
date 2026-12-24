import $ from 'jquery';
import { initSalesInvoice, initSalesInvoiceEdit } from './sales-invoice';
import { initPurchaseInvoice } from './purchase-invoice';
import { initSalesInvoicePages } from './sales-invoices';
import { initCrudPages } from './crud';
import { initDebitNotePages } from './debit-notes';
import { initCreditNotePages } from './credit-notes';
import { initReceiptPages } from './receipts';
import { initDashboard } from './dashboard';
import { initActionMenus } from './action-menu';
import { initListToolbar } from './list-toolbar';
import { initDataTable } from './data-table';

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
    xhrFields: {
        withCredentials: true,
    },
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

    $('#company-switcher-select').on('change', function () {
        $('#company-switcher').trigger('submit');
    });

    const $userMenu = $('[data-user-menu]');
    const $userMenuTrigger = $userMenu.find('[data-user-menu-trigger]');
    const $userMenuPanel = $userMenu.find('[data-user-menu-panel]');

    function userMenuItems() {
        return $userMenuPanel.find('select, [role="menuitem"]');
    }

    function closeUserMenu() {
        $userMenuTrigger.attr('aria-expanded', 'false');
        $userMenuPanel.addClass('hidden').attr('hidden', true);
    }

    function openUserMenu(focusFirst) {
        $userMenuTrigger.attr('aria-expanded', 'true');
        $userMenuPanel.removeClass('hidden').removeAttr('hidden');

        if (focusFirst) {
            userMenuItems().first().trigger('focus');
        }
    }

    $userMenuTrigger.on('click', function (event) {
        event.stopPropagation();

        if ($userMenuTrigger.attr('aria-expanded') === 'true') {
            closeUserMenu();
            return;
        }

        openUserMenu();
    });

    $userMenuTrigger.on('keydown', function (event) {
        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openUserMenu(true);
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            openUserMenu();
            userMenuItems().last().trigger('focus');
        }
    });

    $userMenuPanel.on('click', function (event) {
        event.stopPropagation();
    });

    $userMenuPanel.on('keydown', function (event) {
        const $items = userMenuItems();
        const index = $items.index(document.activeElement);

        if (event.key === 'Escape') {
            event.preventDefault();
            closeUserMenu();
            $userMenuTrigger.trigger('focus');
            return;
        }

        if ($(document.activeElement).is('select')) {
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            $items.eq((index + 1) % $items.length).trigger('focus');
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            $items.eq((index - 1 + $items.length) % $items.length).trigger('focus');
        }
    });

    $(document).on('click', closeUserMenu);

    $(document).on('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        if ($userMenuTrigger.attr('aria-expanded') === 'true') {
            closeUserMenu();
            $userMenuTrigger.trigger('focus');
            return;
        }

        const $openModal = $('[data-modal]').not('.hidden').last();

        if ($openModal.length) {
            const opener = $openModal.data('modal-opener');
            closeModal($openModal);

            if (opener) {
                $(opener).trigger('focus');
            }

            return;
        }

        if (!$('#app-sidebar').hasClass('-translate-x-full') && window.matchMedia('(max-width: 1023px)').matches) {
            closeSidebar();
            $('#sidebar-toggle').trigger('focus');
        }
    });

    $(document).on('click', '[data-modal-open]', function () {
        const name = $(this).data('modal-open');
        $(`#${name}`).data('modal-opener', this);
        openModal(name);
        $(`#${name}`).find('button[data-modal-close]').first().trigger('focus');
    });

    $(document).on('click', '[data-modal-close]', function () {
        const $modal = $(this).closest('[data-modal]');
        const opener = $modal.data('modal-opener');
        closeModal($modal);

        if (opener) {
            $(opener).trigger('focus');
        }
    });

    $('#demo-validate').on('click', function () {
        showValidationErrors({
            customer_email: ['The customer email field is required.'],
            payment_method: ['The payment method field is required.'],
        }, '#demo-form');
    });

    initSalesInvoice();
    initSalesInvoiceEdit();
    initPurchaseInvoice();
    initSalesInvoicePages();
    initCrudPages();
    initDebitNotePages();
    initCreditNotePages();
    initReceiptPages();
    initDashboard();
    initActionMenus();
    initListToolbar();
    initDataTable();
});
