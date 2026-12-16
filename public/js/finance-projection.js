(() => {
    const planner = document.querySelector('[data-planner]');
    if (!planner) return;

    const menu = planner.querySelector('.plan-nav');
    const links = [...menu.querySelectorAll('[data-plan-link]')];
    const sections = [...planner.querySelectorAll('[data-plan-section]')];
    const orbita = () => document.documentElement.dataset.financeAppearance === 'orbita';
    const valid = name => links.some(link => link.dataset.planLink === name);
    const sectionOf = el => el?.closest('[data-plan-section]')?.dataset.planSection;
    const fromHash = () => sectionOf(document.getElementById(location.hash.slice(1)));
    const key = '__FINANCE_PLANNER_RETURN__';

    // Al regresar de guardar o validar, solo se recuerda la sección, nunca sus datos.
    let previous;
    try {
        if (planner.hasAttribute('data-plan-response')) previous = sessionStorage.getItem(key);
        sessionStorage.removeItem(key);
    } catch { /* El Planificador también funciona sin almacenamiento. */ }

    function show(name) {
        if (!valid(name)) name = planner.dataset.planInitial;
        links.forEach(link => {
            if (link.dataset.planLink === name) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        });
        sections.forEach(section => {
            section.toggleAttribute('data-plan-inactive', !section.dataset.planSection.split(' ').includes(name));
        });
    }

    // Las secciones se ocultan solo con el CSS de Órbita. Los formularios siguen en el DOM.
    planner.addEventListener('click', event => {
        const link = event.target.closest('a[href^="#plan-"]');
        if (!link || !orbita() || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const name = link.hash.slice(6);
        if (!valid(name)) return;
        event.preventDefault();
        show(name);
        history.replaceState(history.state, '', link.hash);
        if (!menu.contains(link)) menu.scrollIntoView({ block: 'start' });
        if (!menu.contains(link) || event.detail === 0) {
            document.getElementById(link.hash.slice(1)).focus({ preventScroll: true });
        }
    });

    planner.addEventListener('submit', event => {
        const section = sectionOf(event.target);
        if (!valid(section) || event.defaultPrevented) return;
        try { sessionStorage.setItem(key, section); } catch { /* Preferencia opcional. */ }
    });

    // Si se cambia de diseño al editar desde Clásico, conservar el campo activo.
    planner.addEventListener('focusin', event => {
        const name = sectionOf(event.target);
        if (!orbita() && valid(name)) show(name);
    });
    window.addEventListener('hashchange', () => show(fromHash()));
    show(previous || fromHash());
})();
