(() => {
    const form = document.querySelector('[data-copy-review]');
    if (!form) return;

    const rows = Array.from(form.querySelectorAll('[name="selected[]"]:enabled'), check => ({
        check,
        amount: check.closest('[data-copy-row]').querySelector('input[type="number"]'),
    }));
    const all = form.querySelector('#template-select-all');
    const summary = form.querySelector('[data-copy-selection]');
    const confirm = form.querySelector('[data-copy-confirm]');
    const pesos = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

    // El total se refiere a la selección actual. Laravel valida y descarta los duplicados al guardar.
    const refresh = () => {
        const selected = rows.filter(row => row.check.checked);
        const count = selected.length;
        const valid = selected.every(({ amount }) => amount.value !== '' && amount.validity.valid);
        const cents = selected.reduce((total, { amount }) => total + Math.round(amount.valueAsNumber * 100), 0);

        if (all) {
            all.checked = count > 0 && count === rows.length;
            all.indeterminate = count > 0 && count < rows.length;
        }
        summary.textContent = count === 0
            ? 'Sin selección'
            : count + (count === 1 ? ' seleccionado · ' : ' seleccionados · ') + (valid ? pesos.format(cents / 100) : 'Revisa los importes');
        confirm.disabled = count === 0;
    };

    if (all) {
        all.closest('[data-template-select-all]').hidden = false;
        all.addEventListener('change', () => {
            rows.forEach(({ check }) => { check.checked = all.checked; });
            refresh();
        });
    }
    form.addEventListener('input', event => {
        // El evento input del selector general se dispara antes de change.
        if (event.target !== all) refresh();
    });
    window.addEventListener('pageshow', refresh);
    refresh();
})();
