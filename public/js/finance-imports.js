(() => {
    const scope = document.querySelector('.finance-imports');
    if (!scope) return;

    const filter = scope.querySelector('[data-import-filter]');
    const rows = Array.from(scope.querySelectorAll('[data-import-line]'));
    const count = scope.querySelector('[data-import-count]');
    const empty = scope.querySelector('[data-import-empty]');

    // Solo cambia qué filas se muestran. El servidor confirma la vista previa completa.
    function refresh() {
        if (!filter) return;
        let visible = 0;
        for (const row of rows) {
            const matches = filter.value === 'warning'
                ? row.hasAttribute('data-import-warning')
                : filter.value === 'all' || row.dataset.importState === filter.value;
            row.hidden = !matches;
            if (matches) visible++;
        }
        empty.hidden = visible !== 0;
        count.textContent = visible + ' de ' + rows.length + (rows.length === 1 ? ' fila' : ' filas');
        scope.querySelector('.table-responsive').scrollTop = 0;
    }

    if (filter) {
        scope.querySelector('[data-import-filters]').hidden = false;
        filter.addEventListener('change', refresh);
        window.addEventListener('pageshow', refresh);
    }
})();
