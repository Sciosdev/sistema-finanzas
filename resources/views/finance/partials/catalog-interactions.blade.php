<script>
(() => {
    const catalog = document.querySelector('.finance-catalog');
    const editor = catalog.querySelector('#catalog-edit');
    const rows = Array.from(editor.querySelectorAll('[data-catalog-row]'));

    function updatePreview(row, field) {
        if (field.name === 'is_active') {
            field.labels[0].textContent = field.checked ? 'Activa' : 'Inactiva';
        } else if (field.type === 'color') {
            const dot = row.querySelector('[data-catalog-color]');
            if (dot) dot.style.backgroundColor = field.value;
        }
    }

    for (const row of rows) {
        updatePreview(row, row.querySelector('input[type="color"]'));
    }

    editor.addEventListener('input', ({ target }) => {
        const current = target.closest('[data-catalog-row]');
        if (!current || !target.name) return;

        updatePreview(current, target);

        // Cuentas conserva dos formularios independientes. Al rotar el teléfono
        // se muestra el mismo borrador y solo se envía el formulario elegido.
        if (!catalog.classList.contains('catalog-accounts')) return;
        const other = rows.find(row => row !== current && row.dataset.catalogRow === current.dataset.catalogRow);
        if (!other) return;

        const field = other.querySelector(`[name="${target.name}"]:not([type="hidden"])`);
        if (!field) return;
        if (field.type === 'checkbox') field.checked = target.checked;
        else field.value = target.value;
        updatePreview(other, field);
    });

    const retry = catalog.querySelector('[data-catalog-retry]');
    retry?.addEventListener('click', () => {
        const row = rows.find(item => item.dataset.catalogRow === retry.dataset.catalogRetry && item.getClientRects().length);
        row?.querySelector('[name="name"]').focus();
    });
})();
</script>
