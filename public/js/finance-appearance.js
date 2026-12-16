// Se ejecuta en el <head>, después de la hoja de estilos y antes del primer pintado.
(() => {
    'use strict';

    const root = document.documentElement;
    const key = '__FINANCE_APPEARANCE__';
    const pickerSelector = '[data-finance-appearance-picker]';
    const choiceSelector = '[data-appearance-choice]';

    // Si el CSS no llegó, conservar Clásico y los selectores ocultos.
    if (getComputedStyle(root).getPropertyValue('--finance-appearance-ready').trim() !== '1') return;

    function preference() {
        try {
            return sessionStorage.getItem(key) === 'orbita' ? 'orbita' : 'classic';
        } catch {
            return root.dataset.financeAppearance || 'classic';
        }
    }

    function apply(design) {
        root.dataset.financeAppearance = design;
        document.querySelectorAll(pickerSelector).forEach(picker => {
            picker.querySelectorAll(choiceSelector).forEach(button => {
                button.setAttribute('aria-pressed', String(button.dataset.appearanceChoice === design));
            });
            picker.hidden = false;
        });
        document.dispatchEvent(new Event('finance:appearance'));
    }

    function select(button) {
        const design = button.dataset.appearanceChoice;
        if (design !== 'classic' && design !== 'orbita') return;

        apply(design);
        try {
            sessionStorage.setItem(key, design);
        } catch {
            // El navegador puede impedir la escritura. La vista actual sigue funcionando.
        }
    }

    function setupDock(dock) {
        const items = [...dock.querySelectorAll('.finance-bottom-nav-item')];
        dock.addEventListener('keydown', event => {
            if (root.dataset.financeAppearance !== 'orbita' || event.altKey || event.ctrlKey || event.metaKey) return;
            const index = items.indexOf(event.target);
            if (index < 0) return;
            const next = {
                ArrowLeft: (index + items.length - 1) % items.length,
                ArrowRight: (index + 1) % items.length,
                Home: 0,
                End: items.length - 1,
            }[event.key];
            if (!Number.isInteger(next)) return;
            event.preventDefault();
            items[next].focus({ preventScroll: true });
        });

        // Cada enlace carga otra página Blade. Usar solo el índice de origen para
        // animar la entrada, sin persistir rutas ni interceptar la navegación.
        if (!document.referrer || !dock.getClientRects().length || root.dataset.financeAppearance !== 'orbita'
            || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const previous = new URL(document.referrer);
        if (previous.origin !== location.origin || previous.pathname === '/login') return;
        let from = items.findIndex(item => item.href && new URL(item.href).pathname === previous.pathname);
        if (from === 1 && previous.searchParams.get('capture') === '1') from = 2;
        if (from < 0) from = previous.pathname === '/' || previous.pathname === '/dashboard/index' ? 0 : items.length - 1;
        dock.style.setProperty('--ob-tab', from);
        dock.getBoundingClientRect();
        dock.style.removeProperty('--ob-tab');
    }

    root.dataset.financeAppearance = preference();
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll(pickerSelector).forEach(picker => {
            // Cambiar con el puntero no debe interrumpir la edición de un campo.
            picker.addEventListener('mousedown', event => {
                if (event.button === 0 && document.activeElement.matches('input, textarea, select, [contenteditable]')) {
                    event.preventDefault();
                }
            });

            picker.addEventListener('click', event => {
                const button = event.target.closest(choiceSelector);
                if (button) select(button);
            });
        });
        apply(root.dataset.financeAppearance);
        const dock = document.querySelector('.finance-bottom-nav');
        if (dock) setupDock(dock);
    });

    // Al regresar desde el historial puede restaurarse el DOM de la apariencia anterior.
    window.addEventListener('pageshow', event => {
        if (event.persisted) apply(preference());
    });
})();
