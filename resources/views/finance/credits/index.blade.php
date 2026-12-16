@extends('layouts.vertical', ['title' => 'Créditos'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $creditorSummaries = collect($creditorSummaries ?? []);
    $summaryWithoutOnix = $summaryWithoutOnix ?? [];
    $paySelectionMonths = [
        $currentMonthLabel => 'Este mes · '.\App\Support\FinanceMonth::parse($currentMonthLabel)->locale('es')->translatedFormat('F Y'),
        $nextMonthLabel => 'Adelantar próximo mes · '.\App\Support\FinanceMonth::parse($nextMonthLabel)->locale('es')->translatedFormat('F Y'),
    ];
@endphp

@include('finance.partials.flash')

@if (session('recalculated') && count(session('recalculated')) > 0)
    <div class="alert alert-info">
        <strong>Créditos recalculados según el ciclo de su tarjeta:</strong>
        <ul class="mb-0 mt-2">
            @foreach (session('recalculated') as $row)
                <li>
                    <strong>{{ $row['name'] }}</strong> ({{ $row['card'] }}):
                    {{ $row['from'] }} → <strong>{{ $row['to'] }}</strong>
                </li>
            @endforeach
        </ul>
    </div>
@endif

@php
    $creditView = match (true) {
        (bool) old('payment_correction_form') => 'corrections',
        (bool) old('card_refund_form') => 'refunds',
        $errors->has('manual.*'), old('amount_mode') !== null => 'new',
        default => 'list',
    };
@endphp
<div class="finance-credits" data-credit-default="{{ $creditView }}">
<div class="row align-items-center mb-3 credit-heading">
    <div class="col-md-7">
        <h1 class="h4 mb-0 fw-semibold">Créditos manuales</h1>
    </div>
    <div class="col-md-5 text-md-end mt-2 mt-md-0">
        <form method="POST" action="{{ route('finance.credits.recalculate-dates') }}" class="d-inline"
              onsubmit="return confirm('Recalculará la fecha de pago de los créditos existentes según el corte/pago de su tarjeta. No cambia montos ni pagos. ¿Continuar?');">
            @csrf
            <button type="submit" class="btn btn-outline-primary">
                <i data-lucide="refresh-cw" class="me-1"></i>Recalcular fechas con el ciclo de tarjeta
            </button>
        </form>
    </div>
</div>

<div class="row g-3 mb-3 credit-overview" id="credit-overview">
    <div class="col-xl col-md-6 credit-extra">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Deuda total en créditos</p>
                <h4 class="fw-semibold text-primary mb-0">{{ $money($summary['total'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-6 credit-extra">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Pagado acumulado</p>
                <h4 class="fw-semibold text-success mb-0">{{ $money($summary['paid'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-6 credit-extra">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Pagado este mes</p>
                <h4 class="fw-semibold text-info mb-0">{{ $money($summary['paid_this_month'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-6 credit-extra">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Pendiente total</p>
                <h4 class="fw-semibold text-warning mb-0">{{ $money($summary['pending'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl col-md-6 credit-extra">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Créditos activos</p>
                <h4 class="fw-semibold mb-0">{{ $summary['active_count'] ?? 0 }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-6 credit-current">
        <div class="card mb-0 h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted mb-1">Debes pagar este mes</p>
                    <h4 class="fw-semibold text-warning mb-0">{{ $money($summary['current_month'] ?? 0) }}</h4>
                </div>
                <span class="badge badge-soft-primary">{{ $currentMonthLabel }}</span>
            </div>
        </div>
    </div>
    <div class="col-xl-6 credit-next">
        <div class="card mb-0 h-100">
            <div class="card-body d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted mb-1">Debes pagar el siguiente mes</p>
                    <h4 class="fw-semibold text-warning mb-0">{{ $money($summary['next_month'] ?? 0) }}</h4>
                </div>
                <span class="badge badge-soft-primary">{{ $nextMonthLabel }}</span>
            </div>
        </div>
    </div>
    @if ($creditLineSummary['has_limits'] ?? false)
        <div class="col-12 credit-available">
            <div class="card mb-0 border border-success border-opacity-25">
                <div class="card-body d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-2">
                    <div>
                        <p class="text-muted mb-1">Crédito disponible en todas tus tarjetas</p>
                        <h3 class="fw-semibold text-success mb-0">{{ $money($creditLineSummary['available']) }}</h3>
                    </div>
                    <div class="text-lg-end small text-muted">
                        Límite total {{ $money($creditLineSummary['limit']) }} · Usado {{ $money($creditLineSummary['used']) }} · {{ $creditLineSummary['cards'] }} {{ $creditLineSummary['cards'] === 1 ? 'tarjeta' : 'tarjetas' }} con límite
                    </div>
                </div>
            </div>
        </div>
    @endif
    <div class="col-12 credit-extra credit-comparison">
        <div class="card mb-0 border border-info border-opacity-25">
            <div class="card-body">
                <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-2 mb-3">
                    <div>
                        <p class="text-muted mb-1">Vista realista sin el crédito del Onix</p>
                        <h5 class="mb-0">Lo que debes en créditos normales, separado del carro.</h5>
                    </div>
                    <span class="badge badge-soft-info align-self-start align-self-lg-center">No incluye créditos llamados Onix ni acreedor Onix</span>
                </div>
                <div class="row g-3">
                    <div class="col-xl-3 col-md-6">
                        <p class="text-muted mb-1">Deuda sin Onix</p>
                        <h4 class="fw-semibold text-info mb-0">{{ $money($summaryWithoutOnix['total'] ?? 0) }}</h4>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <p class="text-muted mb-1">Pendiente sin Onix</p>
                        <h4 class="fw-semibold text-warning mb-0">{{ $money($summaryWithoutOnix['pending'] ?? 0) }}</h4>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <p class="text-muted mb-1">Este mes sin Onix</p>
                        <h4 class="fw-semibold text-warning mb-0">{{ $money($summaryWithoutOnix['current_month'] ?? 0) }}</h4>
                    </div>
                    <div class="col-xl-3 col-md-6">
                        <p class="text-muted mb-1">Siguiente mes sin Onix</p>
                        <h4 class="fw-semibold text-warning mb-0">{{ $money($summaryWithoutOnix['next_month'] ?? 0) }}</h4>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="credit-commands" hidden>
    <nav aria-label="Secciones de créditos">
        <a href="#mis-creditos" data-credit-view="list"><i data-lucide="layers"></i>Mis créditos</a>
        @if ($creditorSummaries->isNotEmpty())
            <a href="#por-acreedor" data-credit-view="creditors"><i data-lucide="wallet"></i>Por acreedor</a>
        @endif
        <a href="#nuevo-credito" data-credit-view="new"><i data-lucide="plus"></i>Nuevo crédito</a>
        <a href="#card-refunds" data-credit-view="refunds"><i data-lucide="undo-2"></i>Devoluciones</a>
        <a href="#payment-corrections" data-credit-view="corrections"><i data-lucide="list-checks"></i>Correcciones</a>
    </nav>
    <button type="button" class="btn" data-credit-more aria-expanded="false" aria-controls="credit-overview">Ver desglose</button>
</div>

@if ($creditorSummaries->isNotEmpty())
    <div class="card" id="por-acreedor" tabindex="-1">
        <div class="card-header d-flex flex-column flex-lg-row justify-content-between gap-2">
            <div>
                <h4 class="card-title mb-1">A quién se le debe</h4>
                <p class="text-muted mb-0">Elige una tarjeta para ver sus créditos. Para pagar, selecciona la cuenta de origen y las cuotas.</p>
            </div>
            <span class="badge badge-soft-primary align-self-lg-center">Saldo pendiente real {{ $money($summary['pending'] ?? 0) }}</span>
        </div>
        <div class="card-body">
            <div class="row g-3">
                @foreach ($creditorSummaries as $creditor)
                    @php
                        $style = $creditor['style'];
                    @endphp
                    <div class="col-xl-3 col-lg-4 col-md-6">
                        <div class="d-flex flex-column h-100">
                        <button
                            type="button"
                            class="w-100 text-start border-0 rounded-2 p-3 flex-grow-1"
                            style="background: {{ $style['soft'] }}; border-left: 4px solid {{ $style['color'] }} !important; cursor: pointer;"
                            title="Filtrar la lista por {{ $creditor['name'] }}"
                            data-credit-creditor="{{ $creditor['key'] }}"
                        >
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="fw-semibold" style="color: {{ $style['text'] }};">{{ $creditor['name'] }}</span>
                                <span class="badge" style="background: {{ $style['color'] }}; color: {{ $style['badge_text'] ?? '#111827' }};">{{ $creditor['count'] }}</span>
                            </div>
                            <div class="row g-2 mt-3">
                                <div class="col-6">
                                    <div class="text-muted small">Este mes se debe</div>
                                    <div class="fw-semibold" style="color: {{ $style['text'] }};">{{ $money($creditor['current_due']) }}</div>
                                </div>
                                <div class="col-6">
                                    <div class="text-muted small">Se pagó este mes</div>
                                    <div class="fw-semibold text-success">{{ $money($creditor['paid_this_month']) }}</div>
                                </div>
                                <div class="col-6">
                                    <div class="text-muted small">Siguiente mes</div>
                                    <div class="fw-semibold text-warning">{{ $money($creditor['next_due']) }}</div>
                                </div>
                                <div class="col-6">
                                    <div class="text-muted small">Total se le debe</div>
                                    <div class="fw-semibold" style="color: {{ $style['text'] }};">{{ $money($creditor['pending']) }}</div>
                                </div>
                            </div>
                            @if (! is_null($creditor['credit_limit'] ?? null))
                                <div class="mt-3 pt-2 border-top" style="border-color: {{ $style['color'] }}33 !important;">
                                    <div class="d-flex flex-wrap justify-content-between gap-1 small" style="color: {{ $style['text'] }};">
                                        <span>Límite {{ $money($creditor['credit_limit']) }}</span>
                                        <span>Usado {{ $money($creditor['used']) }}</span>
                                        <span class="fw-semibold">Disponible {{ $money($creditor['available']) }}</span>
                                    </div>
                                    @if ($creditor['payment_day'])
                                        <div class="text-muted small mt-1">Paga el día {{ $creditor['payment_day'] }} de cada mes</div>
                                    @endif
                                </div>
                            @endif
                        </button>
                        @if (($creditor['current_due'] ?? 0) > 0)
                            <form
                                method="POST"
                                action="{{ route('finance.credits.creditors.pay-month') }}"
                                class="mt-2"
                                data-confirm="¿Pagar {{ $money($creditor['current_due']) }} de {{ $creditor['name'] }} de este mes? Se crearán los movimientos y se marcarán las mensualidades como pagadas."
                                        onsubmit="return confirm(this.dataset.confirm);"
                            >
                                @csrf
                                <input type="hidden" name="account_id" value="{{ $creditor['account_id'] ?? '' }}">
                                <input type="hidden" name="creditor_name" value="{{ $creditor['name'] }}">
                                <label class="form-label small mb-1" for="pay-month-account-{{ $creditor['key'] }}">Cuenta de donde salió</label>
                                <select id="pay-month-account-{{ $creditor['key'] }}" name="payment_account_id" class="form-select form-select-sm mb-2" required>
                                    @foreach ($accounts as $account)
                                        <option value="{{ $account->id }}" @selected(($creditor['payment_account_id'] ?? null) === $account->id)>{{ $account->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm w-100" style="background: {{ $style['color'] }}; color: {{ $style['badge_text'] ?? '#111827' }};">
                                    <i data-lucide="check-check" class="me-1"></i>Pagar el mes ({{ $money($creditor['current_due']) }})
                                </button>
                            </form>
                        @endif
                        @if (! empty($creditor['pending_installments']))
                            <button type="button" class="btn btn-sm btn-outline-light w-100 mt-2"
                                data-bs-toggle="modal" data-bs-target="#pay-select-{{ $creditor['key'] }}">
                                <i data-lucide="list-checks" class="me-1"></i>Seleccionar y pagar
                            </button>
                        @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    @foreach ($creditorSummaries as $creditor)
        @if (! empty($creditor['pending_installments']))
            @php
                $selectionMonth = collect($creditor['pending_installments'])->contains('period_label', $currentMonthLabel)
                    ? $currentMonthLabel : $nextMonthLabel;
            @endphp
            <div class="modal fade" id="pay-select-{{ $creditor['key'] }}" aria-labelledby="pay-select-title-{{ $creditor['key'] }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('finance.credits.installments.pay-selected') }}"
                              data-pay-select-form
                              data-available-cash="{{ number_format($availableCash ?? 0, 2, '.', '') }}"
                              data-credit-available="{{ $creditor['available'] !== null ? number_format($creditor['available'], 2, '.', '') : '' }}"
                              onsubmit="return confirm('¿Pagar las mensualidades seleccionadas? Se crearán los movimientos y se marcarán como pagadas.');">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="pay-select-title-{{ $creditor['key'] }}">Seleccionar y pagar · {{ $creditor['name'] }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                            </div>
                            <div class="modal-body">
                                <p class="text-muted small mb-2">Elige mensualidades de este mes o adelanta las del próximo para liberar crédito disponible. Cada cuota se paga completa y el dinero se registra como salida de hoy, aunque corresponda al próximo mes.</p>
                                <label class="form-label small" for="pay-selected-month-{{ $creditor['key'] }}">Mes de las mensualidades</label>
                                <select id="pay-selected-month-{{ $creditor['key'] }}" class="form-select form-select-sm mb-3" data-pay-select-month>
                                    @foreach ($paySelectionMonths as $month => $label)
                                        <option value="{{ $month }}" @selected($selectionMonth === $month) label="{{ str_replace('Adelantar próximo mes', 'Adelantar', $label) }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                                <label class="form-label small" for="pay-selected-account-{{ $creditor['key'] }}">Cuenta de donde salió</label>
                                <select id="pay-selected-account-{{ $creditor['key'] }}" name="payment_account_id" class="form-select form-select-sm mb-3" required>
                                    @foreach ($accounts as $account)
                                        <option value="{{ $account->id }}" @selected(($creditor['payment_account_id'] ?? null) === $account->id)>{{ $account->name }}</option>
                                    @endforeach
                                </select>
                                <div class="input-group input-group-sm mb-3">
                                    <span class="input-group-text">Auto hasta $</span>
                                    <input type="number" step="0.01" min="0" class="form-control" data-pay-select-target aria-label="Presupuesto para seleccionar cuotas" placeholder="Ej. 1500">
                                    <button type="button" class="btn btn-outline-primary" data-pay-select-auto>Auto-seleccionar</button>
                                </div>
                                <p class="text-muted small mb-2">Precarga las mensualidades por vencimiento más próximo sin pasarse del monto; luego puedes ajustarlas a mano.</p>
                                <div class="alert alert-secondary py-2 mb-2">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span>Vas seleccionando:</span>
                                        <span class="fw-semibold"><span data-pay-select-total>$0.00</span> <span class="text-muted small">(<span data-pay-select-count>0</span> mensualidad(es))</span></span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mt-1">
                                        <span>Te quedas con:</span>
                                        <span class="fw-semibold fs-6" data-pay-select-remaining>$0.00</span>
                                    </div>
                                    @if ($creditor['credit_limit'] !== null)
                                        <div class="d-flex justify-content-between align-items-center mt-1">
                                            <span>Disponible en tarjeta después del pago:</span>
                                            <span class="fw-semibold text-success" data-pay-select-credit-available>{{ $money($creditor['available']) }}</span>
                                        </div>
                                    @endif
                                </div>
                                <p class="text-muted small d-none" data-pay-select-empty>No hay mensualidades pendientes en el mes elegido.</p>
                                <div class="d-flex flex-column gap-1" style="max-height: 45vh; overflow-y: auto;">
                                    @foreach ($creditor['pending_installments'] as $inst)
                                        <label class="d-flex align-items-center justify-content-between gap-2 border rounded p-2 mb-0 {{ $inst['period_label'] !== $selectionMonth ? 'd-none' : '' }}"
                                            data-pay-select-row data-period="{{ $inst['period_label'] }}">
                                            <span class="d-flex align-items-center gap-2">
                                                <input type="checkbox" class="form-check-input mt-0" name="installment_ids[]" value="{{ $inst['id'] }}" data-amount="{{ $inst['amount'] }}" data-pay-select-check @disabled($inst['period_label'] !== $selectionMonth)>
                                                <span>
                                                    <span class="fw-semibold">{{ $inst['credit_name'] }}</span>
                                                    <span class="text-muted small d-block">#{{ $inst['installment_number'] }}/{{ $inst['months'] }} · {{ $inst['period_label'] }}@if ($inst['due_date']) · vence {{ $inst['due_date'] }}@endif</span>
                                                </span>
                                            </span>
                                            <span class="fw-semibold">{{ $money($inst['amount']) }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            <div class="modal-footer justify-content-between">
                                <div role="status" aria-atomic="true">Seleccionado: <span class="fw-semibold" data-pay-select-total>$0.00</span> <span class="text-muted small">(<span data-pay-select-count>0</span> mensualidad(es))</span> · Te quedas con: <span class="fw-semibold" data-pay-select-remaining>$0.00</span></div>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                                    <button type="submit" class="btn btn-sm btn-primary" data-pay-select-submit disabled>Pagar seleccionadas</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
@endif

<div class="card" id="nuevo-credito" tabindex="-1">
    <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <h4 class="card-title mb-0">Nuevo crédito a meses</h4>
        <a href="#carga-manual-creditos" class="credit-manual-shortcut" hidden>Definir fechas y montos por cuota</a>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('finance.credits.store') }}" class="needs-validation" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-md-2">
                    <label class="form-label" for="create-credit-purchase_date">Compra</label>
                    <input id="create-credit-purchase_date" type="date" name="purchase_date" class="form-control" value="{{ old('purchase_date', now()->toDateString()) }}" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="create-credit-name">Concepto / qué fue</label>
                    <input id="create-credit-name" type="text" name="name" class="form-control" value="{{ old('name') }}" placeholder="Amazon, mueble, PASE..." required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="create-credit-amount_mode">Capturar por</label>
                    <select id="create-credit-amount_mode" name="amount_mode" class="form-select">
                        <option value="total" @selected(old('amount_mode', 'total') === 'total')>Total</option>
                        <option value="monthly" @selected(old('amount_mode') === 'monthly')>Pago mensual</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="create-credit-total_amount">Total crédito</label>
                    <input id="create-credit-total_amount" type="number" name="total_amount" class="form-control" step="0.01" min="0.01" value="{{ old('total_amount') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="create-credit-monthly_amount">Pago mensual</label>
                    <input id="create-credit-monthly_amount" type="number" name="monthly_amount" class="form-control" step="0.01" min="0.01" value="{{ old('monthly_amount') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="create-credit-months">Meses</label>
                    <input id="create-credit-months" type="number" name="months" class="form-control" min="1" max="60" value="{{ old('months', 1) }}" required>
                </div>
                <div class="col-md-2 js-cycle-field">
                    <label class="form-label" for="create-credit-first_due_month">Primer mes</label>
                    <input id="create-credit-first_due_month" type="month" name="first_due_month" class="form-control" value="{{ old('first_due_month', now()->format('Y-m')) }}">
                </div>
                <div class="col-md-2 js-cycle-field">
                    <label class="form-label" for="create-credit-due_day">Vence día</label>
                    <input id="create-credit-due_day" type="number" name="due_day" class="form-control" min="1" max="31" value="{{ old('due_day') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="create-credit-planned_payment_day">Día previsto</label>
                    <input id="create-credit-planned_payment_day" type="number" name="planned_payment_day" class="form-control" min="1" max="31" value="{{ old('planned_payment_day') }}" placeholder="Opcional">
                    <small class="text-muted">Para planear el pago antes del vencimiento.</small>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="create-credit-account_id">Cuenta</label>
                    <select id="create-credit-account_id" name="account_id" class="form-select" data-credit-account>
                        <option value="">-</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}"
                                @if ($account->hasCreditCycle()) data-has-cycle="1" data-statement-day="{{ (int) $account->statement_day }}" data-payment-day="{{ (int) $account->payment_day }}" @endif
                                @selected((string) old('account_id') === (string) $account->id)>{{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 js-cycle-note d-none">
                    <div class="alert alert-info py-2 px-3 mb-0 small">
                        <i data-lucide="info" class="me-1"></i><span class="js-cycle-note-text"></span>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="create-credit-category_id">Categoría</label>
                    <select id="create-credit-category_id" name="category_id" class="form-select">
                        <option value="">-</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-12">
                    <label class="form-label" for="create-credit-notes">Notas / identificación</label>
                    <input id="create-credit-notes" type="text" name="notes" class="form-control" value="{{ old('notes') }}" placeholder="Tarjeta, folio, porque fue, quien lo debe pagar...">
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="plus" class="me-1"></i>Crear
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div id="mis-creditos" tabindex="-1">
@if ($credits->isNotEmpty())
    <div class="card" id="credits-list-anchor">
        <div class="card-body d-flex flex-column gap-2">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="text-muted small me-1"><i data-lucide="filter" class="me-1"></i>Estado:</span>
                <button type="button" class="btn btn-sm btn-outline-success" data-credit-status="owed">Debo</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-credit-status="paid">Pagados</button>
                <button type="button" class="btn btn-sm btn-outline-warning" data-credit-status="current-month">Este mes</button>
                <button type="button" class="btn btn-sm btn-outline-primary" data-credit-status="all">Todos</button>
                <span class="ms-auto small text-muted" id="credits-filter-status" role="status">Mostrando {{ $credits->count() }} de {{ $credits->count() }} {{ $credits->count() === 1 ? 'crédito' : 'créditos' }}</span>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="text-muted small me-1"><i data-lucide="wallet" class="me-1"></i>Acreedor:</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-credit-creditor="all">Todos</button>
                @foreach ($creditorSummaries as $creditor)
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        data-credit-creditor="{{ $creditor['key'] }}"
                    >
                        {{ $creditor['name'] }}
                        <span class="badge text-bg-secondary ms-1">{{ $creditor['count'] }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>
@endif

@forelse ($credits as $credit)
    @include('finance.credits.card')
@empty
    <div class="card">
        <div class="card-body text-center text-muted py-4">Sin créditos</div>
    </div>
@endforelse
</div>

@php
    $manualInstallmentRows = old('manual.installments', [
        ['due_date' => '', 'amount' => '', 'notes' => ''],
    ]);
    $manualFormHasErrors = $errors->has('manual.*');
@endphp
@include('finance.credits.card-refunds')
@include('finance.credits.payment-corrections')

<div class="card mt-4" id="carga-manual-creditos" tabindex="-1">
    <div class="card-header d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div>
            <h4 class="card-title mb-1">Carga manual de crédito</h4>
            <p class="text-muted small mb-0">Tú defines la cuenta, la fecha y el monto exacto de cada mensualidad.</p>
        </div>
        <button
            type="button"
            class="btn btn-outline-primary"
            data-bs-toggle="collapse"
            data-bs-target="#form-carga-manual-creditos"
            aria-expanded="{{ $manualFormHasErrors ? 'true' : 'false' }}"
            aria-controls="form-carga-manual-creditos"
        >
            <i data-lucide="calendar-plus" class="me-1"></i>Capturar crédito manual
        </button>
    </div>
    <div id="form-carga-manual-creditos" class="collapse {{ $manualFormHasErrors ? 'show' : '' }}">
        <div class="card-body">
            <div class="alert alert-info">
                <div class="fw-semibold mb-1">Este calendario queda protegido.</div>
                <div class="small">No usa el día de corte ni el día de pago de la cuenta, y el botón de recalcular fechas no lo modifica.</div>
            </div>

            <form method="POST" action="{{ route('finance.credits.manual.store') }}" class="needs-validation" novalidate data-manual-credit-form>
                @csrf
                <div class="row g-3">
                    <div class="col-md-2">
                        <label class="form-label" for="create-credit-manual-purchase_date">Fecha del crédito</label>
                        <input id="create-credit-manual-purchase_date" type="date" name="manual[purchase_date]" class="form-control" value="{{ old('manual.purchase_date', now()->toDateString()) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="create-credit-manual-name">Concepto / qué fue</label>
                        <input id="create-credit-manual-name" type="text" name="manual[name]" class="form-control" value="{{ old('manual.name') }}" placeholder="Disposición de efectivo NU, compra, préstamo..." required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="create-credit-manual-account_id">Cuenta / acreedor</label>
                        <select id="create-credit-manual-account_id" name="manual[account_id]" class="form-select" required>
                            <option value="">Selecciona una cuenta</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}" @selected((string) old('manual.account_id') === (string) $account->id)>{{ $account->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="create-credit-manual-category_id">Categoría</label>
                        <select id="create-credit-manual-category_id" name="manual[category_id]" class="form-select">
                            <option value="">-</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('manual.category_id') === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="create-credit-manual-notes">Notas / identificación</label>
                        <input id="create-credit-manual-notes" type="text" name="manual[notes]" class="form-control" value="{{ old('manual.notes') }}" placeholder="Folio, motivo, capital recibido, intereses u otra referencia">
                    </div>
                </div>

                <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mt-4 mb-2">
                    <div>
                        <h5 class="mb-1">Mensualidades</h5>
                        <p class="text-muted small mb-0">Captura la fecha límite y el monto tal como aparecen en la app o estado de cuenta.</p>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-manual-add-installment>
                        <i data-lucide="plus" class="me-1"></i>Agregar mensualidad
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 52px;">#</th>
                                <th style="min-width: 170px;">Fecha límite</th>
                                <th style="min-width: 150px;">Monto</th>
                                <th style="min-width: 240px;">Notas</th>
                                <th style="width: 56px;"></th>
                            </tr>
                        </thead>
                        <tbody data-manual-installments>
                            @foreach ($manualInstallmentRows as $index => $row)
                                <tr data-manual-installment-row data-index="{{ $index }}">
                                    <td class="fw-semibold" data-manual-number>{{ $loop->iteration }}</td>
                                    <td>
                                        <input
                                            type="date"
                                            aria-label="Fecha límite de la mensualidad" name="manual[installments][{{ $index }}][due_date]"
                                            class="form-control form-control-sm"
                                            value="{{ $row['due_date'] ?? '' }}"
                                            required
                                        >
                                    </td>
                                    <td>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">$</span>
                                            <input
                                                type="number"
                                                aria-label="Monto de la mensualidad" name="manual[installments][{{ $index }}][amount]"
                                                class="form-control text-end"
                                                step="0.01"
                                                min="0.01"
                                                value="{{ $row['amount'] ?? '' }}"
                                                inputmode="decimal"
                                                required
                                                data-manual-amount
                                            >
                                        </div>
                                    </td>
                                    <td>
                                        <input
                                            type="text"
                                            aria-label="Notas de la mensualidad" name="manual[installments][{{ $index }}][notes]"
                                            class="form-control form-control-sm"
                                            value="{{ $row['notes'] ?? '' }}"
                                            placeholder="Opcional"
                                        >
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Quitar mensualidad" data-manual-remove-installment>
                                            <i data-lucide="trash-2"></i>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <template data-manual-installment-template>
                    <tr data-manual-installment-row data-index="__INDEX__">
                        <td class="fw-semibold" data-manual-number></td>
                        <td>
                            <input type="date" aria-label="Fecha límite de la mensualidad" name="manual[installments][__INDEX__][due_date]" class="form-control form-control-sm" required>
                        </td>
                        <td>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">$</span>
                                <input type="number" aria-label="Monto de la mensualidad" name="manual[installments][__INDEX__][amount]" class="form-control text-end" step="0.01" min="0.01" inputmode="decimal" required data-manual-amount>
                            </div>
                        </td>
                        <td>
                            <input type="text" aria-label="Notas de la mensualidad" name="manual[installments][__INDEX__][notes]" class="form-control form-control-sm" placeholder="Opcional">
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger" title="Quitar mensualidad" aria-label="Quitar mensualidad" data-manual-remove-installment>
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </td>
                    </tr>
                </template>

                <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 border-top pt-3 mt-3">
                    <div>
                        <span class="text-muted">Mensualidades:</span>
                        <span class="fw-semibold me-3" data-manual-count>0</span>
                        <span class="text-muted">Total:</span>
                        <span class="fw-bold text-primary" data-manual-total>$0.00</span>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="save" class="me-1"></i>Crear crédito manual
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('js/finance-credits.js') }}?v={{ config('finance.version') }}"></script>
<script>
    (function () {
        var cards = Array.prototype.slice.call(document.querySelectorAll('.finance-credit-card'));
        if (cards.length === 0) {
            return;
        }

        var status = document.getElementById('credits-filter-status');
        var anchor = document.getElementById('credits-list-anchor');
        var statusButtons = Array.prototype.slice.call(document.querySelectorAll('[data-credit-status]'));
        // Incluye los botones de la barra Y los tiles de resumen de arriba.
        var creditorButtons = Array.prototype.slice.call(document.querySelectorAll('[data-credit-creditor]'));

        // Dos filtros independientes que se COMBINAN (Y): estado + acreedor.
        var activeStatus = @json($expandedCreditId && ($creditTotals[$expandedCreditId]['balance_due'] ?? 0) <= 0.005 ? 'paid' : 'owed');   // por defecto: lo que debo
        var activeCreditor = 'all';  // por defecto: todos los acreedores

        function matchesStatus(card) {
            var balance = parseFloat(card.getAttribute('data-balance') || '0');

            if (activeStatus === 'owed') {
                // Medio centavo de margen para no colar residuales por redondeo.
                return balance > 0.005;
            }
            if (activeStatus === 'paid') {
                return balance <= 0.005;
            }
            if (activeStatus === 'current-month') {
                return parseFloat(card.getAttribute('data-current-due') || '0') > 0;
            }

            return true; // 'all'
        }

        function matchesCreditor(card) {
            return activeCreditor === 'all'
                || card.getAttribute('data-creditor-key') === activeCreditor;
        }

        function setActive(buttons, attr, value) {
            buttons.forEach(function (btn) {
                var selected = btn.getAttribute(attr) === value;
                btn.classList.toggle('active', selected);
                btn.setAttribute('aria-pressed', selected);
            });
        }

        function apply() {
            var shown = 0;

            cards.forEach(function (card) {
                var show = matchesStatus(card) && matchesCreditor(card);
                card.style.display = show ? '' : 'none';
                if (show) {
                    shown++;
                }
            });

            if (status) {
                status.textContent = 'Mostrando ' + shown + ' de ' + cards.length + (cards.length === 1 ? ' crédito' : ' créditos');
            }

            setActive(statusButtons, 'data-credit-status', activeStatus);
            setActive(creditorButtons, 'data-credit-creditor', activeCreditor);
        }

        statusButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activeStatus = btn.getAttribute('data-credit-status');
                apply();
            });
        });

        creditorButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                activeCreditor = btn.getAttribute('data-credit-creditor');
                apply();

                // Los tiles de resumen están arriba; al elegir un acreedor
                // llevamos la vista a la lista filtrada.
                if (anchor) {
                    anchor.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth', block: 'start' });
                }
            });
        });

        document.addEventListener('finance:credit-reveal', function (event) {
            var card = event.target.closest('.finance-credit-card');
            if (!card) { return; }
            if (!matchesStatus(card)) {
                activeStatus = parseFloat(card.getAttribute('data-balance') || '0') > 0.005 ? 'owed' : 'paid';
            }
            if (!matchesCreditor(card)) { activeCreditor = 'all'; }
            apply();
        });
        // Al abrir: solo los que debo, salvo un enlace a un crédito pagado.
        apply();
    })();

    // Pago por selección: suma en vivo del total de las mensualidades marcadas.
    (function () {
        var forms = Array.prototype.slice.call(document.querySelectorAll('[data-pay-select-form]'));

        forms.forEach(function (form) {
            var totalEls = Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-total]'));
            var countEls = Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-count]'));
            var remainingEls = Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-remaining]'));
            var creditAvailableEls = Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-credit-available]'));
            var submitEl = form.querySelector('[data-pay-select-submit]');
            var availableCash = parseFloat(form.getAttribute('data-available-cash')) || 0;
            var creditAvailable = parseFloat(form.getAttribute('data-credit-available')) || 0;
            var monthEl = form.querySelector('[data-pay-select-month]');
            var rows = Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-row]'));
            var emptyEl = form.querySelector('[data-pay-select-empty]');

            function money(value) {
                var sign = value < 0 ? '-' : '';
                return sign + '$' + Math.abs(value).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function recalc() {
                var totalCents = 0;
                var count = 0;
                Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-check]:checked:not(:disabled)')).forEach(function (cb) {
                    totalCents += Math.round((parseFloat(cb.getAttribute('data-amount')) || 0) * 100);
                    count++;
                });
                var total = totalCents / 100;
                totalEls.forEach(function (el) { el.textContent = money(total); });
                countEls.forEach(function (el) { el.textContent = count; });

                var remaining = availableCash - total;
                remainingEls.forEach(function (el) {
                    el.textContent = money(remaining);
                    el.classList.toggle('text-danger', remaining < 0);
                });
                creditAvailableEls.forEach(function (el) { el.textContent = money(creditAvailable + total); });

                if (submitEl) { submitEl.disabled = count === 0; }
            }

            function filterMonth() {
                var visibleCount = 0;
                rows.forEach(function (row) {
                    var visible = row.getAttribute('data-period') === monthEl.value;
                    var check = row.querySelector('[data-pay-select-check]');
                    row.classList.toggle('d-none', !visible);
                    check.disabled = !visible;
                    if (!visible) { check.checked = false; }
                    if (visible) { visibleCount++; }
                });
                if (emptyEl) { emptyEl.classList.toggle('d-none', visibleCount > 0); }
                recalc();
            }

            form.addEventListener('change', function (e) {
                if (e.target === monthEl) {
                    filterMonth();
                } else if (e.target && e.target.matches('[data-pay-select-check]')) {
                    recalc();
                }
            });

            // Auto-seleccionar hasta un monto: marca las mensualidades por orden
            // (vencimiento más próximo) mientras quepan sin pasarse del presupuesto.
            var autoBtn = form.querySelector('[data-pay-select-auto]');
            var targetEl = form.querySelector('[data-pay-select-target]');
            var checks = Array.prototype.slice.call(form.querySelectorAll('[data-pay-select-check]'));

            function autoSelect() {
                var budget = parseFloat(targetEl && targetEl.value) || 0;
                if (budget <= 0) {
                    return;
                }
                var running = 0;
                checks.forEach(function (cb) {
                    var amount = parseFloat(cb.getAttribute('data-amount')) || 0;
                    if (!cb.disabled && running + amount <= budget + 0.005) {
                        cb.checked = true;
                        running += amount;
                    } else {
                        cb.checked = false;
                    }
                });
                recalc();
            }

            if (autoBtn) {
                autoBtn.addEventListener('click', autoSelect);
            }
            if (targetEl) {
                targetEl.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        autoSelect();
                    }
                });
            }

            filterMonth();
        });
    })();

    // Carga manual: agrega/quita mensualidades, propone el mes siguiente y
    // calcula el total sin aplicar el ciclo automático de ninguna cuenta.
    (function () {
        var form = document.querySelector('[data-manual-credit-form]');
        if (!form) {
            return;
        }

        var body = form.querySelector('[data-manual-installments]');
        var template = form.querySelector('[data-manual-installment-template]');
        var addButton = form.querySelector('[data-manual-add-installment]');
        var countElement = form.querySelector('[data-manual-count]');
        var totalElement = form.querySelector('[data-manual-total]');
        var nextIndex = 0;

        Array.prototype.slice.call(body.querySelectorAll('[data-manual-installment-row]')).forEach(function (row) {
            nextIndex = Math.max(nextIndex, (parseInt(row.getAttribute('data-index'), 10) || 0) + 1);
        });

        function rows() {
            return Array.prototype.slice.call(body.querySelectorAll('[data-manual-installment-row]'));
        }

        function nextMonthDate(value) {
            var parts = String(value || '').split('-');
            if (parts.length !== 3) {
                return '';
            }

            var year = parseInt(parts[0], 10);
            var month = parseInt(parts[1], 10) - 1;
            var day = parseInt(parts[2], 10);
            if (!year || Number.isNaN(month) || !day) {
                return '';
            }

            var nextTotal = year * 12 + month + 1;
            var nextYear = Math.floor(nextTotal / 12);
            var nextMonth = nextTotal % 12;
            var daysInMonth = new Date(nextYear, nextMonth + 1, 0).getDate();
            var nextDay = Math.min(day, daysInMonth);

            return String(nextYear).padStart(4, '0')
                + '-' + String(nextMonth + 1).padStart(2, '0')
                + '-' + String(nextDay).padStart(2, '0');
        }

        function recalculate() {
            var currentRows = rows();
            var total = 0;

            currentRows.forEach(function (row, index) {
                var number = row.querySelector('[data-manual-number]');
                var amount = row.querySelector('[data-manual-amount]');

                if (number) {
                    number.textContent = index + 1;
                }
                total += parseFloat(amount && amount.value) || 0;
            });

            if (countElement) {
                countElement.textContent = currentRows.length;
            }
            if (totalElement) {
                totalElement.textContent = '$' + total.toLocaleString('es-MX', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            }

            currentRows.forEach(function (row) {
                var removeButton = row.querySelector('[data-manual-remove-installment]');
                if (removeButton) {
                    removeButton.disabled = currentRows.length === 1;
                }
            });

            if (addButton) {
                addButton.disabled = currentRows.length >= 60;
            }
        }

        function addInstallment() {
            var currentRows = rows();
            if (currentRows.length >= 60) {
                return;
            }

            var previous = currentRows.length ? currentRows[currentRows.length - 1] : null;
            var previousDate = previous ? previous.querySelector('input[type="date"]') : null;
            var previousAmount = previous ? previous.querySelector('[data-manual-amount]') : null;
            var html = template.innerHTML.split('__INDEX__').join(String(nextIndex));

            body.insertAdjacentHTML('beforeend', html);

            var newRow = body.querySelector('[data-manual-installment-row][data-index="' + nextIndex + '"]');
            nextIndex++;

            if (newRow) {
                var newDate = newRow.querySelector('input[type="date"]');
                var newAmount = newRow.querySelector('[data-manual-amount]');

                if (newDate && previousDate) {
                    newDate.value = nextMonthDate(previousDate.value);
                }
                if (newAmount && previousAmount) {
                    newAmount.value = previousAmount.value;
                }
            }

            recalculate();
            if (window.lucide) {
                window.lucide.createIcons();
            }
        }

        if (addButton) {
            addButton.addEventListener('click', addInstallment);
        }

        body.addEventListener('click', function (event) {
            var removeButton = event.target.closest('[data-manual-remove-installment]');
            if (!removeButton || rows().length === 1) {
                return;
            }

            var row = removeButton.closest('[data-manual-installment-row]');
            if (row) {
                row.remove();
                recalculate();
            }
        });

        body.addEventListener('input', function (event) {
            if (event.target && event.target.matches('[data-manual-amount]')) {
                recalculate();
            }
        });

        recalculate();
    })();

    // Cuando la tarjeta seleccionada ya tiene su ciclo (corte/pago) en Cuentas,
    // el sistema calcula sola la fecha de pago: ocultamos "Primer mes" y "Día
    // pago" y mostramos cuándo se pagará. Si la cuenta no tiene ciclo, se siguen
    // capturando a mano. Misma regla que Account::firstDueDateFor en el servidor.
    (function () {
        var MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
            'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        function computeDue(purchaseStr, statementDay, paymentDay) {
            var parts = String(purchaseStr).split('-');
            if (parts.length < 3) {
                return null;
            }
            var year = parseInt(parts[0], 10);
            var month = parseInt(parts[1], 10) - 1; // 0-based
            var day = parseInt(parts[2], 10);

            var closeTotal = year * 12 + month;
            if (day > statementDay) {
                closeTotal += 1;
            }
            var dueTotal = closeTotal;
            if (paymentDay <= statementDay) {
                dueTotal += 1;
            }

            var dueYear = Math.floor(dueTotal / 12);
            var dueMonth = dueTotal % 12;
            var daysInMonth = new Date(dueYear, dueMonth + 1, 0).getDate();
            var dueDay = Math.min(paymentDay, daysInMonth);

            return { year: dueYear, month: dueMonth, day: dueDay };
        }

        function update(form) {
            var select = form.querySelector('[data-credit-account]');
            if (!select) {
                return;
            }
            var option = select.options[select.selectedIndex];
            var hasCycle = option && option.getAttribute('data-has-cycle') === '1';
            var fields = form.querySelectorAll('.js-cycle-field');
            var note = form.querySelector('.js-cycle-note');
            var noteText = form.querySelector('.js-cycle-note-text');

            for (var i = 0; i < fields.length; i++) {
                fields[i].classList.toggle('d-none', !!hasCycle);
            }

            if (!hasCycle) {
                if (note) { note.classList.add('d-none'); }
                return;
            }

            var statementDay = parseInt(option.getAttribute('data-statement-day'), 10);
            var paymentDay = parseInt(option.getAttribute('data-payment-day'), 10);
            var cardName = option.textContent.trim();
            var cycleText = ' (corte día ' + statementDay + ', pago día ' + paymentDay + ')';

            var purchase = form.querySelector('input[name="purchase_date"]');
            var text;
            var due = purchase && purchase.value ? computeDue(purchase.value, statementDay, paymentDay) : null;

            if (due) {
                text = 'Con el ciclo de ' + cardName + cycleText + ', este crédito se pagará el '
                    + due.day + ' de ' + MONTHS[due.month] + ' de ' + due.year
                    + '. No necesitas capturar primer mes ni día de pago.';
            } else {
                text = 'La fecha de pago se calcula con el ciclo de ' + cardName + cycleText
                    + '. No necesitas capturar primer mes ni día de pago.';
            }

            if (noteText) { noteText.textContent = text; }
            if (note) { note.classList.remove('d-none'); }
        }

        function initializeCreditCycles(root) {
        var selects = root.querySelectorAll('[data-credit-account]');
        Array.prototype.forEach.call(selects, function (select) {
            if (select.dataset.cycleInitialized) { return; }
            select.dataset.cycleInitialized = '1';
            var form = select.closest('form');
            if (!form) {
                return;
            }
            select.addEventListener('change', function () { update(form); });
            var purchase = form.querySelector('input[name="purchase_date"]');
            if (purchase) {
                purchase.addEventListener('change', function () { update(form); });
            }
            update(form);
        });
        }
        initializeCreditCycles(document);
        document.addEventListener('finance:credit-details-loaded', function (event) {
            initializeCreditCycles(event.target);
        });
    })();

    // "Pagado y crear movimiento": el egreso se fecha el dia que el usuario dice
    // que pago, no el dia que la tarjeta lo cobra. La fecha vive en el campo
    // "Pagado" de la misma fila (pertenece al form de guardar), asi que la
    // copiamos al enviar. Si esta vacia se queda la de hoy, que ya viene puesta.
    document.addEventListener('submit', function (event) {
        var hidden = event.target.querySelector('[data-paid-on-from]');
        if (!hidden) { return; }
        var typed = document.querySelector(
            'input[name="paid_on"][form="' + hidden.getAttribute('data-paid-on-from') + '"]'
        );
        if (typed && typed.value) { hidden.value = typed.value; }
    });
</script>
@endsection
