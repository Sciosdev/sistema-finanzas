(() => {
    'use strict';

    // La validación de Bootstrap corre sobre el formulario antes de llegar a document.
    const captures = '[data-movement-form], [data-cut-form]';
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!form.matches(captures) || event.defaultPrevented) return;
        if (form.hasAttribute('aria-busy')) {
            event.preventDefault();
            return;
        }
        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }
        form.setAttribute('aria-busy', 'true');
        form.querySelector('[type="submit"]').disabled = true;
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll(captures).forEach(form => {
            if (form.getAttribute('aria-busy') !== 'true') return;
            form.removeAttribute('aria-busy');
            form.querySelector('[type="submit"]').disabled = false;
        });
    });

    const selection = document.querySelector('#bulk-movements-form, #suggestions-apply-form');
    if (!selection) return;

    // En el historial, la tabla y las tarjetas de celular representan los mismos registros.
    const rows = Array.from(document.querySelectorAll('input[name="ids[]"]')).filter(row => row.form === selection);
    const toggles = document.querySelectorAll('#bulk-select-all, #bulk-select-all-bottom, #bulk-select-mobile, #sug-select-all');
    const counter = selection.querySelector('[aria-live]');
    const total = new Set(rows.map(row => row.value)).size;
    const selected = () => new Set(rows.filter(row => row.checked).map(row => row.value));

    function updateSelection(ids) {
        rows.forEach(row => { row.checked = ids.has(row.value); });
        toggles.forEach(toggle => {
            toggle.disabled = total === 0;
            toggle.checked = total > 0 && ids.size === total;
            toggle.indeterminate = ids.size > 0 && ids.size < total;
        });
        counter.textContent = ids.size;
    }

    toggles.forEach(toggle => toggle.addEventListener('change', () => {
        updateSelection(new Set(toggle.checked ? rows.map(row => row.value) : []));
    }));
    rows.forEach(row => row.addEventListener('change', () => {
        const ids = selected();
        if (!row.checked) ids.delete(row.value);
        updateSelection(ids);
    }));
    updateSelection(selected());
    window.addEventListener('pageshow', () => updateSelection(selected()));

    selection.addEventListener('formdata', event => {
        event.formData.delete('ids[]');
        selected().forEach(id => event.formData.append('ids[]', id));
    });
    selection.addEventListener('submit', event => {
        const count = selected().size;
        if (!count) {
            event.preventDefault();
            alert('Selecciona al menos un movimiento.');
            return;
        }
        const action = selection.id === 'bulk-movements-form' ? 'los cambios' : 'las sugerencias elegidas';
        if (!confirm('Se aplicarán ' + action + ' a ' + count + (count === 1 ? ' movimiento.' : ' movimientos.') + ' ¿Continuar?')) {
            event.preventDefault();
        }
    });
})();
