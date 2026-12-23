const MENU_GAP = 4;
const VIEWPORT_PADDING = 8;
const SCROLL_IGNORE_MS = 200;

let ignoreScrollUntil = 0;

function menus() {
    return $('[data-action-menu]');
}

function panelFor($menu) {
    const menuId = $menu.find('[data-action-menu-trigger]').attr('aria-controls');

    return $(`#${menuId}`);
}

function itemsFor($panel) {
    return $panel.find('[role="menuitem"]');
}

function closeMenu($menu) {
    const $trigger = $menu.find('[data-action-menu-trigger]');
    const $panel = panelFor($menu);

    $trigger.attr('aria-expanded', 'false');
    $panel.addClass('hidden').attr('hidden', true).css({
        top: '',
        left: '',
        visibility: '',
    });

    if ($panel.data('action-menu-home')) {
        $menu.append($panel);
        $panel.removeData('action-menu-home');
    }
}

function closeAllMenus() {
    menus().each(function () {
        closeMenu($(this));
    });
}

function positionPanel($trigger, $panel) {
    const triggerRect = $trigger[0].getBoundingClientRect();

    $panel.removeClass('hidden').removeAttr('hidden').css({
        visibility: 'hidden',
        top: '0px',
        left: '0px',
    });

    const panelWidth = $panel.outerWidth();
    const panelHeight = $panel.outerHeight();
    let top = triggerRect.bottom + MENU_GAP;
    let left = triggerRect.right - panelWidth;

    if (top + panelHeight > window.innerHeight - VIEWPORT_PADDING) {
        top = triggerRect.top - panelHeight - MENU_GAP;
    }

    if (top < VIEWPORT_PADDING) {
        top = VIEWPORT_PADDING;
    }

    if (left < VIEWPORT_PADDING) {
        left = VIEWPORT_PADDING;
    }

    if (left + panelWidth > window.innerWidth - VIEWPORT_PADDING) {
        left = window.innerWidth - panelWidth - VIEWPORT_PADDING;
    }

    $panel.css({
        top: `${top}px`,
        left: `${left}px`,
        visibility: 'visible',
    });
}

function openMenu($menu, focusPosition) {
    const $trigger = $menu.find('[data-action-menu-trigger]');
    const $panel = panelFor($menu);

    closeAllMenus();
    ignoreScrollUntil = Date.now() + SCROLL_IGNORE_MS;

    $panel.data('action-menu-home', true);
    $('body').append($panel);
    $trigger.attr('aria-expanded', 'true');
    positionPanel($trigger, $panel);

    const $items = itemsFor($panel);

    if (!$items.length) {
        return;
    }

    if (focusPosition === 'last') {
        $items.last().trigger('focus');
        return;
    }

    if (focusPosition === 'first') {
        $items.first().trigger('focus');
    }
}

function focusItem($panel, nextIndex) {
    const $items = itemsFor($panel);

    if (!$items.length) {
        return;
    }

    const lastIndex = $items.length - 1;
    let index = nextIndex;

    if (index < 0) {
        index = lastIndex;
    }

    if (index > lastIndex) {
        index = 0;
    }

    $items.eq(index).trigger('focus');
}

export function initActionMenus() {
    $(document).on('click', '[data-action-menu-trigger]', function (event) {
        event.preventDefault();
        event.stopPropagation();

        const $menu = $(this).closest('[data-action-menu]');
        const isOpen = $(this).attr('aria-expanded') === 'true';

        if (isOpen) {
            closeMenu($menu);
            return;
        }

        openMenu($menu);
    });

    $(document).on('keydown', '[data-action-menu-trigger]', function (event) {
        const $menu = $(this).closest('[data-action-menu]');

        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openMenu($menu, 'first');
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            openMenu($menu, 'last');
        }
    });

    $(document).on('keydown', '[data-action-menu-panel]', function (event) {
        const $panel = $(this);
        const $items = itemsFor($panel);
        const currentIndex = $items.index(document.activeElement);

        if (event.key === 'Escape') {
            event.preventDefault();
            const menuId = $panel.attr('id');
            const $trigger = $(`[aria-controls="${menuId}"]`);
            closeAllMenus();
            $trigger.trigger('focus');
            return;
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            focusItem($panel, currentIndex + 1);
            return;
        }

        if (event.key === 'ArrowUp') {
            event.preventDefault();
            focusItem($panel, currentIndex - 1);
            return;
        }

        if (event.key === 'Home') {
            event.preventDefault();
            focusItem($panel, 0);
            return;
        }

        if (event.key === 'End') {
            event.preventDefault();
            focusItem($panel, $items.length - 1);
            return;
        }

        if (event.key === 'Tab') {
            closeAllMenus();
        }
    });

    $(document).on('click', '[data-action-menu-panel] [role="menuitem"]', function () {
        window.setTimeout(closeAllMenus, 0);
    });

    $(document).on('click', function (event) {
        if ($(event.target).closest('[data-action-menu], [data-action-menu-panel]').length) {
            return;
        }

        closeAllMenus();
    });

    $(document).on('keydown', function (event) {
        if (event.key !== 'Escape') {
            return;
        }

        const $openTrigger = $('[data-action-menu-trigger][aria-expanded="true"]').first();

        if (!$openTrigger.length) {
            return;
        }

        closeAllMenus();
        $openTrigger.trigger('focus');
    });

    window.addEventListener('scroll', function () {
        if (Date.now() < ignoreScrollUntil) {
            return;
        }

        closeAllMenus();
    }, true);
    window.addEventListener('resize', closeAllMenus);
}
