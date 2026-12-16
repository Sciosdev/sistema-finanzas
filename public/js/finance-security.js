// Solo cambia la sección visible. Cada acción conserva su formulario y la autorización del servidor.
(() => {
    const page = document.querySelector('.finance-security');
    if (!page) return;

    const nav = page.querySelector('.security-nav');
    const links = [...nav.querySelectorAll('a')];
    const sections = [...page.querySelectorAll('.security-section')];
    const saved = page.querySelector('#security-restore-saved');
    const backup = saved.elements.namedItem('backup');
    const fileName = saved.querySelector('output');
    const isOrbita = () => document.documentElement.dataset.financeAppearance === 'orbita';

    function select(section) {
        for (const item of sections) item.classList.toggle('is-current', item === section);
        for (const link of links) {
            if (link.hash === '#' + section.id) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        }
    }

    function sync() {
        const target = document.getElementById(location.hash.slice(1));
        const section = page.querySelector('.security-section:focus-within')
            || target?.closest('.security-section')
            || document.getElementById(page.dataset.securityDefault);
        if (sections.includes(section)) select(section);
    }

    function openSection(hash) {
        const target = document.getElementById(hash.slice(1));
        const section = target?.closest('.security-section');
        if (!sections.includes(section)) return;

        select(section);
        if (location.hash !== hash) history.pushState(null, '', hash);
        if (target === section) {
            nav.scrollIntoView({ block: 'nearest' });
        } else {
            target.focus({ preventScroll: true });
            target.scrollIntoView({ block: 'start' });
        }
    }

    function describeBackup() {
        // El nombre del respaldo puede no caber en el selector de un teléfono.
        fileName.textContent = backup.value ? backup.selectedOptions[0].text.trim() : '';
    }

    // La confirmación corresponde al archivo que se acaba de revisar.
    backup.addEventListener('change', () => {
        saved.elements.namedItem('confirm_phrase').value = '';
        describeBackup();
    });
    page.querySelector('#security-package').addEventListener('change', () => {
        page.querySelector('#security-upload-phrase').value = '';
    });
    page.querySelector('#security-restore').addEventListener('reset', event => {
        if (event.target === saved) fileName.textContent = '';
        if (!isOrbita()) return;
        openSection('#security-overview');
        nav.querySelector('[aria-current]').focus();
    });
    page.addEventListener('click', event => {
        if (!isOrbita() || event.defaultPrevented) return;

        const choose = event.target.closest('[data-security-choose]');
        if (choose) {
            backup.value = choose.dataset.securityChoose;
            saved.elements.namedItem('confirm_phrase').value = '';
            describeBackup();
            openSection('#security-restore');
            backup.focus({ preventScroll: true });
            nav.scrollIntoView({ block: 'start' });
            return;
        }

        const link = event.target.closest('.security-nav a, .security-links a, .security-trash-link');
        if (!link || event.metaKey || event.altKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        openSection(link.hash);
    });

    document.addEventListener('finance:appearance', sync);
    window.addEventListener('hashchange', () => {
        if (!isOrbita()) return;
        const target = document.getElementById(location.hash.slice(1));
        if (target !== nav) select(target?.closest('.security-section') || document.getElementById(page.dataset.securityDefault));
    });
    window.addEventListener('pageshow', () => {
        sync();
        describeBackup();
    });

    sync();
    describeBackup();
    page.classList.add('security-ready');
})();
