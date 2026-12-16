(function () {
    'use strict';

    var loads = new WeakMap();

    function initializeWorkspace() {
        const page = document.querySelector('.finance-credits');
        if (!page) return;

        const menu = page.querySelector('.credit-commands');
        const links = [...menu.querySelectorAll('[data-credit-view]')];
        const more = menu.querySelector('[data-credit-more]');
        const orbita = () => document.documentElement.dataset.financeAppearance === 'orbita';

        function select(view) {
            page.dataset.creditPanel = view;
            links.forEach(link => {
                if (link.dataset.creditView === view) link.setAttribute('aria-current', 'location');
                else link.removeAttribute('aria-current');
            });
        }

        function showTarget() {
            const link = links.find(item => item.hash === location.hash);
            if (link) select(link.dataset.creditView);
            else if (location.hash === '#carga-manual-creditos') select('new');
            else select(page.dataset.creditDefault);
        }

        function syncAppearance() {
            menu.hidden = !orbita();
            page.querySelector('.credit-manual-shortcut').hidden = !orbita();
        }

        more.addEventListener('click', () => {
            const expanded = page.toggleAttribute('data-credit-expanded');
            more.setAttribute('aria-expanded', expanded);
            more.textContent = expanded ? 'Ocultar desglose' : 'Ver desglose';
        });

        menu.addEventListener('click', event => {
            const link = event.target.closest('[data-credit-view]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            select(link.dataset.creditView);
            history.replaceState(history.state, '', link.hash);
            if (event.detail === 0) {
                const panel = document.querySelector(link.hash);
                panel.tabIndex = -1;
                panel.focus({ preventScroll: true });
            }
        });

        page.addEventListener('focusin', event => {
            if (orbita()) return;
            const link = links.find(item => document.querySelector(item.hash)?.contains(event.target));
            if (link) select(link.dataset.creditView);
            if (event.target.closest('#carga-manual-creditos')) select('new');
        });

        // El filtro existente desplaza la página a la lista. Mostrarla antes del desplazamiento.
        page.addEventListener('click', event => {
            if (!orbita()) return;
            if (event.target.closest('#por-acreedor [data-credit-creditor]')) {
                select('list');
                history.replaceState(history.state, '', '#mis-creditos');
                if (event.detail === 0) document.getElementById('mis-creditos').focus({ preventScroll: true });
            }
            const anchor = event.target.closest('a[href^="#"]');
            const link = anchor && links.find(item => item.hash === anchor.hash);
            if (link) select(link.dataset.creditView);
        }, true);

        page.addEventListener('finance:credit-reveal', () => select('list'));
        document.addEventListener('finance:appearance', syncAppearance);
        window.addEventListener('hashchange', showTarget);
        showTarget();
        syncAppearance();
    }

    function rememberCredit(content) {
        var url = new URL(window.location.href);
        url.searchParams.set('credit', content.dataset.creditId);
        if (url.hash && !url.hash.endsWith('-' + content.dataset.creditId)) {
            url.hash = 'credit-' + content.dataset.creditId;
        }
        window.history.replaceState(null, '', url);
    }

    function loadDetails(details) {
        var content = details.querySelector('[data-credit-detail-content]');
        if (!content) { return Promise.resolve(false); }
        rememberCredit(content);
        if (content.dataset.loaded === '1') { return Promise.resolve(true); }
        if (loads.has(details)) { return loads.get(details); }

        content.setAttribute('aria-busy', 'true');
        content.innerHTML = '<div class="card-body text-muted" role="status">Cargando mensualidades…</div>';

        var promise = fetch(content.dataset.url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            if (!response.ok || response.headers.get('X-Finance-Credit-Details') !== content.dataset.creditId) {
                throw new Error('No se pudo consultar el crédito.');
            }
            return response.text();
        }).then(function (html) {
            content.innerHTML = html;
            content.dataset.loaded = '1';
            content.dispatchEvent(new CustomEvent('finance:credit-details-loaded', { bubbles: true }));
            if (window.lucide) { window.lucide.createIcons(); }
            return true;
        }).catch(function () {
            content.innerHTML = '<div class="card-body"><p role="alert">No se pudieron cargar las mensualidades. Vuelve a intentarlo o abre el crédito en una página completa.</p><button type="button" class="btn btn-outline-primary me-2" data-credit-retry>Reintentar</button><a class="btn btn-outline-secondary" data-credit-fallback>Abrir crédito</a></div>';
            var fallback = new URL(window.location.href);
            fallback.searchParams.set('credit', content.dataset.creditId);
            fallback.hash = 'credit-' + content.dataset.creditId;
            content.querySelector('[data-credit-fallback]').href = fallback.href;
            return false;
        }).finally(function () {
            content.removeAttribute('aria-busy');
            loads.delete(details);
        });
        loads.set(details, promise);
        return promise;
    }

    function reveal(hash, scroll) {
        var match = /^#(?:credit|free-payments|installments)-(\d+)$/.exec(hash || '');
        if (!match) { return; }
        var card = document.getElementById('credit-' + match[1]);
        if (!card) { return; }
        var details = card.querySelector('[data-credit-details]');
        card.dispatchEvent(new CustomEvent('finance:credit-reveal', { bubbles: true }));
        details.open = true;
        loadDetails(details).then(function (loaded) {
            var target = loaded ? document.getElementById(hash.slice(1)) : card;
            if (!scroll || !target) { return; }
            // Pendientes puede señalar una fila dentro del crédito. Solo se enfoca
            // la versión visible (tabla o móvil) de la sección ya autorizada.
            var isInstallment = hash.startsWith('#installments-');
            var key = isInstallment ? 'installment' : 'free_payment';
            var id = new URLSearchParams(location.search).get(key);
            if (loaded && (isInstallment || hash.startsWith('#free-payments-')) && /^\d+$/.test(id)) {
                var attr = isInstallment ? 'data-credit-installment' : 'data-credit-payment';
                var row = Array.from(target.querySelectorAll('[' + attr + '="' + id + '"]'))
                    .find(function (item) { return item.getClientRects().length; });
                if (row) {
                    // El navegador enfoca primero el ancla de la sección al cargar.
                    // Después de ese salto, da el foco a la fila sin interrumpir la edición.
                    var focusRow = function () {
                        if (!details.open || location.hash !== hash || !row.getClientRects().length) { return; }
                        var active = document.activeElement;
                        if (active !== document.body && active !== target && active !== row && !active.closest('[data-credit-open]')) { return; }
                        row.tabIndex = -1;
                        row.focus({ preventScroll: true });
                        row.scrollIntoView({ block: row.offsetHeight > window.innerHeight * 0.75 ? 'start' : 'center' });
                    };
                    if (document.readyState === 'complete') {
                        requestAnimationFrame(focusRow);
                    } else {
                        window.addEventListener('load', function () { requestAnimationFrame(focusRow); }, { once: true });
                    }
                    return;
                }
            }
            target.scrollIntoView({ block: 'start' });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initializeWorkspace();
        document.querySelectorAll('[data-credit-details]').forEach(function (details) {
            details.addEventListener('toggle', function () {
                if (details.open) { loadDetails(details); }
            });
        });
        reveal(window.location.hash, true);
        window.addEventListener('hashchange', function () { reveal(window.location.hash, true); });
    });

    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-credit-open]');
        if (link) {
            event.preventDefault();
            var hash = link.getAttribute('href');
            reveal(hash, true);
            window.history.replaceState(null, '', hash);
        }
        var retry = event.target.closest('[data-credit-retry]');
        if (retry) {
            var details = retry.closest('[data-credit-details]');
            loadDetails(details).then(function (loaded) {
                if (details.open) {
                    var target = details.querySelector(loaded ? 'summary' : '[data-credit-retry]');
                    target?.focus({ preventScroll: true });
                }
            });
        }
    });

})();
