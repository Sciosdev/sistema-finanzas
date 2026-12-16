(() => {
    const flow = document.querySelector('[data-flow]');
    if (!flow) return;

    const menu = flow.querySelector('.flow-menu');
    const views = [...menu.querySelectorAll('[data-flow-view]')];
    const isOrbita = () => document.documentElement.dataset.financeAppearance === 'orbita';

    function select(view) {
        flow.dataset.flowPanel = view;
        for (const item of views) {
            if (item.dataset.flowView === view) item.setAttribute('aria-current', 'location');
            else item.removeAttribute('aria-current');
        }
    }

    function fromLocation() {
        const target = views.find(item => item.hash === location.hash);
        select(target?.dataset.flowView ?? (flow.hasAttribute('data-flow-create-error') ? 'new' : 'list'));
    }

    function syncAppearance() {
        menu.hidden = !isOrbita();
        // Conservar el formulario en uso al cambiar de apariencia.
        if (isOrbita()) {
            const active = flow.querySelector('.flow-new:focus-within, .flow-copy:focus-within');
            if (active) select(active.classList.contains('flow-new') ? 'new' : 'copy');
        }
    }

    menu.addEventListener('click', event => {
        const link = event.target.closest('[data-flow-view]');
        if (!link || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        event.preventDefault();
        select(link.dataset.flowView);
        history.replaceState(history.state, '', link.hash);
        if (event.detail === 0) document.querySelector(link.hash)?.focus({ preventScroll: true });
    });
    window.addEventListener('hashchange', fromLocation);
    document.addEventListener('finance:appearance', syncAppearance);
    fromLocation();
    syncAppearance();

    const editing = flow.querySelector('.flow-list td[colspan] form');
    if (editing && isOrbita() && !location.hash) {
        editing.querySelector('input:not([type="hidden"])')?.focus({ preventScroll: true });
        editing.scrollIntoView({ block: 'center' });
    }
})();
