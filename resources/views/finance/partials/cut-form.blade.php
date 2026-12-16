@php
    $suggestedBalances = $suggestedBalances ?? [];
    $previousBalances = $previousBalances ?? [];
    $previousCutDate = $previousCutDate ?? null;
    $hasBaseline = ! empty($suggestedBalances) && $previousCutDate;
    $suggestionDate = today()->toDateString();
    $onCutsPage = request()->routeIs('finance.cuts.index');
@endphp
<form method="POST" action="{{ route('finance.cuts.store') }}" class="needs-validation" novalidate data-cut-form data-suggestion-date="{{ $suggestionDate }}">
    @csrf
    @if ($hasBaseline)
        <div class="alert alert-info py-2 mb-3 cut-hint">
            <i data-lucide="info" class="me-1" aria-hidden="true"></i>
            Saldos sugeridos para hoy a partir del corte del {{ $previousCutDate->format('d/m/Y') }} y los movimientos posteriores. Ajusta cada monto al saldo real.
        </div>
    @endif
    <div class="row g-3 cut-fields">
        <div class="col-md-4">
            <label class="form-label" for="cut-date">Fecha del corte</label>
            <input id="cut-date" type="date" name="cut_date" class="form-control" value="{{ old('cut_date', $suggestionDate) }}" required
                   @error('cut_date') aria-invalid="true" aria-describedby="cut-date-error" @enderror>
            @error('cut_date') <small class="invalid-feedback d-block" id="cut-date-error">{{ $message }}</small> @enderror
            <small class="cut-date-note" hidden>Si ya hay un corte en esta fecha, se actualizará.</small>
        </div>
        @foreach ($accounts as $account)
            <div class="col-md-4 cut-account">
                <label class="form-label" for="cut-balance-{{ $account->id }}">
                    <span class="cut-dot" aria-hidden="true" hidden style="background-color: {{ preg_match('/^#[0-9a-f]{6}$/i', $account->color ?? '') ? $account->color : '#4d5761' }}"></span>
                    {{ $account->name }}
                </label>
                <div class="input-group">
                    <span class="input-group-text" aria-hidden="true">$</span>
                    <input type="number" name="balances[{{ $account->id }}]" class="form-control" step="0.01" min="0"
                           id="cut-balance-{{ $account->id }}" inputmode="decimal" aria-describedby="cut-info-{{ $account->id }}"
                           value="{{ old('balances.' . $account->id, $suggestedBalances[$account->id] ?? 0) }}"
                           data-cut-balance data-account-name="{{ $account->name }}"
                           @if ($hasBaseline && isset($suggestedBalances[$account->id])) data-expected="{{ $suggestedBalances[$account->id] }}" @endif
                           @error('balances.' . $account->id) aria-invalid="true" @enderror
                           onfocus="this.select()" onmouseup="return false;">
                </div>
                <div id="cut-info-{{ $account->id }}">
                    @error('balances.' . $account->id) <small class="invalid-feedback d-block">{{ $message }}</small> @enderror
                    @if (isset($previousBalances[$account->id]))
                        <small class="text-muted">Anterior: ${{ number_format($previousBalances[$account->id], 2) }}</small>
                    @endif
                    <small data-cut-diff @unless ($onCutsPage) hidden @endunless></small>
                </div>
            </div>
        @endforeach
        <div class="col-12">
            <label class="form-label" for="cut-notes">Notas</label>
            <input id="cut-notes" type="text" name="notes" class="form-control" value="{{ old('notes') }}">
        </div>
        @if ($hasBaseline)
            <div class="col-12 cut-feedback" @unless ($onCutsPage) hidden @endunless>
                <div class="alert alert-secondary py-2 mb-0 d-none" role="status" data-cut-summary></div>
            </div>
        @endif
        <div class="col-12 d-flex justify-content-end cut-actions">
            <div class="cut-total" hidden>
                <span>Total declarado</span>
                <strong data-cut-total>—</strong>
            </div>
            <button type="submit" class="btn btn-primary">
                <i data-lucide="check-circle" class="me-1" aria-hidden="true"></i>Conciliar
            </button>
        </div>
    </div>
</form>

@once
<script>
    // Resumen y Cortes usan la misma sugerencia para hoy. La conciliación
    // definitiva, incluidos los rendimientos automáticos, se hace al guardar.
    document.addEventListener('DOMContentLoaded', () => {
        const pesos = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
        const amount = cents => pesos.format(cents / 100);

        document.querySelectorAll('[data-cut-form]').forEach(form => {
            const date = form.elements.namedItem('cut_date');
            const balances = form.querySelectorAll('[data-cut-balance]');
            const total = form.querySelector('[data-cut-total]');
            const summary = form.querySelector('[data-cut-summary]');

            const refresh = () => {
                const today = date.value === form.dataset.suggestionDate;
                const differences = [];
                let cents = 0;
                let valid = true;

                balances.forEach(input => {
                    const note = input.closest('.cut-account').querySelector('[data-cut-diff]');
                    note.className = note.hidden ? '' : 'd-block';
                    note.textContent = '';
                    if (!input.validity.valid) {
                        valid = false;
                        note.textContent = 'Revisa el saldo.';
                        note.classList.add('text-danger');
                        return;
                    }

                    // El controlador interpreta un saldo vacío como cero.
                    const real = Math.round(Number(input.value) * 100);
                    cents += real;
                    if (!input.value) note.textContent = 'Vacío se guarda como $0.00. ';
                    if (!today || !input.hasAttribute('data-expected')) return;

                    const expected = Math.round(Number(input.dataset.expected) * 100);
                    const diff = real - expected;
                    note.textContent += 'Sugerido ' + amount(expected) + ' · ';
                    if (Math.abs(diff) <= 1) {
                        note.textContent += 'coincide';
                        note.classList.add('text-success');
                    } else {
                        note.textContent += (diff < 0 ? 'faltan ' : 'sobran ') + amount(Math.abs(diff));
                        note.classList.add(diff < 0 ? 'text-danger' : 'text-warning');
                        differences.push(input.dataset.accountName + ' (' + (diff < 0 ? '−' : '+') + amount(Math.abs(diff)) + ')');
                    }
                });

                total.textContent = valid ? amount(cents) : '—';
                if (!summary) return;

                const matches = today && valid && !differences.length;
                summary.classList.remove('d-none', 'alert-secondary');
                summary.classList.toggle('alert-success', matches);
                summary.classList.toggle('alert-warning', !matches);
                if (!today) {
                    summary.textContent = 'Los saldos sugeridos corresponden a hoy. Revisa los importes para la fecha elegida antes de conciliar.';
                } else if (!valid) {
                    summary.textContent = 'Revisa los saldos señalados antes de conciliar.';
                } else {
                    summary.textContent = matches
                        ? 'Los saldos coinciden con las sugerencias.'
                        : 'Diferencias contra lo sugerido · ' + differences.join(', ');
                }
            };

            form.addEventListener('input', event => {
                if (event.target === date || event.target.matches('[data-cut-balance]')) refresh();
            });
            window.addEventListener('pageshow', event => {
                if (event.persisted) refresh();
            });
            refresh();
        });
    });
</script>
@endonce
