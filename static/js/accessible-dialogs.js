/* Integra o teclado com os diálogos que as telas abrem por classe ou hidden. */
(() => {
    const dialogs = [...document.querySelectorAll(
        '.place-modal[role="dialog"], #placeLightbox, #placeNotice, .social-dialog[role="dialog"]'
    )];
    if (!dialogs.length) return;

    const priorFocus = new Map();
    const stack = [];
    const isOpen = dialog => !dialog.hidden &&
        (dialog.classList.contains('is-open') || ['placeLightbox', 'placeNotice'].includes(dialog.id));
    const controls = dialog => [...dialog.querySelectorAll(
        'a[href], button, input, select, textarea, [tabindex]'
    )].filter(element => !element.disabled && element.tabIndex >= 0 && element.getClientRects().length);

    const synchronize = () => {
        for (const dialog of dialogs) {
            if (!isOpen(dialog) && priorFocus.has(dialog)) {
                const index = stack.indexOf(dialog);
                const wasTop = index === stack.length - 1;
                stack.splice(index, 1);
                const trigger = priorFocus.get(dialog);
                priorFocus.delete(dialog);
                if (wasTop && trigger?.isConnected && trigger.getClientRects().length) trigger.focus();
            }
        }
        for (const dialog of dialogs) {
            if (!isOpen(dialog) || priorFocus.has(dialog)) continue;
            const current = document.activeElement;
            priorFocus.set(dialog, dialog.contains(current) ? lastExternalFocus : current);
            stack.push(dialog);
            dialog.tabIndex = -1;
            (controls(dialog)[0] || dialog).focus();
        }
    };

    let lastExternalFocus = document.activeElement;
    document.addEventListener('focusin', event => {
        if (document.body.classList.contains('report-modal-open')) return;
        const top = stack.at(-1);
        if (top && isOpen(top) && !top.contains(event.target)) {
            (controls(top)[0] || top).focus();
        } else if (!dialogs.some(dialog => dialog.contains(event.target))) {
            lastExternalFocus = event.target;
        }
    });

    const observer = new MutationObserver(synchronize);
    for (const dialog of dialogs) observer.observe(dialog, {
        attributes: true, attributeFilter: ['class', 'hidden']
    });
    document.addEventListener('keydown', event => {
        if (document.body.classList.contains('report-modal-open')) return;
        const top = stack.at(-1);
        if (!top || !isOpen(top)) return;
        if (event.key === 'Escape') {
            const close = top.querySelector('[data-dialog-dismiss], [data-close], #closeLightbox, #closePlaceNotice');
            if (close) {
                event.preventDefault();
                event.stopImmediatePropagation();
                close.click();
            }
            return;
        }
        if (event.key !== 'Tab') return;
        const items = controls(top);
        const at = items.indexOf(document.activeElement);
        if (!items.length || at < 0 || (event.shiftKey ? at === 0 : at === items.length - 1)) {
            event.preventDefault();
            (items[event.shiftKey ? items.length - 1 : 0] || top).focus();
        }
    }, true);
    synchronize();
})();
