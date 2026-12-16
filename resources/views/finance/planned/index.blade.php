@extends('layouts.vertical', ['title' => 'Flujo Planeado'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $nextMonthValue = \App\Support\FinanceMonth::parse($monthValue)->addMonth()->format('Y-m');
    $editPaymentId = (int) request('edit');
    $filterStatus = fn ($status) => $status === 'overdue' ? 'pending' : $status;
    $initialFilter = $filterStatus($payments->firstWhere('id', $editPaymentId)?->status ?? 'pending');
    $statusLabels = ['paid' => 'Pagado', 'overdue' => 'Vencido', 'skipped' => 'Omitido'];
    $statusClasses = ['paid' => 'badge-soft-success', 'overdue' => 'badge-soft-danger', 'skipped' => 'badge-soft-secondary'];
    $expenseMovements = $expenseMovements ?? collect();
    $creditInstallmentSummaries = $creditInstallmentSummaries ?? collect();
    $movementCandidatesForPayment = function ($payment) use ($expenseMovements) {
        return $expenseMovements
            ->sortBy(function ($movement) use ($payment) {
                $amountDistance = abs((float) $movement->amount - (float) $payment->amount);
                $dateDistance = $payment->due_date
                    ? abs($movement->happened_on->diffInDays($payment->due_date, false))
                    : 0;

                return str_pad((string) round($amountDistance * 100), 12, '0', STR_PAD_LEFT)
                    . str_pad((string) $dateDistance, 6, '0', STR_PAD_LEFT)
                    . $movement->happened_on->format('Ymd');
            })
            ->take(8)
            ->values();
    };
    $isMatchingAmount = fn ($movement, $payment) => abs((float) $movement->amount - (float) $payment->amount) < 0.01;
@endphp

@include('finance.partials.flash')

<div class="finance-flow flow-payments" data-flow @if ($errors->any() && old('period_month') && ! old('_method')) data-flow-create-error @endif>
<div class="row align-items-center mb-3 flow-heading">
    <div class="col-md-6">
        <h1 class="h4 mb-0 fw-semibold">Flujo planeado</h1>
    </div>
    <div class="col-md-6">
        <form method="GET" action="{{ route('finance.planned.index') }}" class="d-flex justify-content-md-end gap-2">
            <input type="month" name="month" aria-label="Mes de consulta" class="form-control" style="max-width: 180px" value="{{ $monthValue }}">
            <button class="btn btn-outline-primary" type="submit">
                <i data-lucide="calendar-search" class="me-1"></i>Ver
            </button>
        </form>
    </div>
</div>

<div class="row g-3 mb-3 flow-totals">
    <div class="col-xl-3 col-md-6">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Total a pagar este mes</p>
                <h4 class="fw-semibold text-primary mb-1">{{ $money($paymentTotals['total'] ?? 0) }}</h4>
                <small class="text-muted">
                    Pagos: {{ $money($paymentTotals['planned'] ?? 0) }} | Créditos: {{ $money($paymentTotals['credits'] ?? 0) }}
                </small>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Ya pagado</p>
                <h4 class="fw-semibold text-success mb-0">{{ $money($paymentTotals['paid'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Pendiente por pagar</p>
                <h4 class="fw-semibold text-warning mb-1">{{ $money($paymentTotals['pending'] ?? 0) }}</h4>
                <small class="text-muted">Vencido: {{ $money($paymentTotals['overdue'] ?? 0) }}</small>
            </div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Omitido este mes</p>
                <h4 class="fw-semibold text-muted mb-0">{{ $money($paymentTotals['skipped'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
</div>

@foreach ($payments as $payment)
    @php
        $isCreditPaid = $payment->status === 'paid' && (bool) $payment->is_credit;
        $linkedCredit = $payment->creditPurchase;
        $isForcedChargeWindow = $payment->hasForcedChargeWindow();
        $chargeWindowStart = $payment->chargeWindowStart();
        $chargeWindowEnd = $payment->chargeWindowEnd();
        $overdue = in_array($payment->status, ['pending', 'overdue'], true)
            && (
                $payment->status === 'overdue'
                || ($isForcedChargeWindow
                    ? $payment->isAfterChargeWindow(today()->startOfDay())
                    : ($payment->due_date && $payment->due_date->copy()->startOfDay()->lt(today()->startOfDay())))
            );
        $displayStatus = $overdue ? 'overdue' : $payment->status;
        $originLabel = match (true) {
            $isCreditPaid && $linkedCredit => 'Pagado con credito: ' . $linkedCredit->name,
            $isCreditPaid => 'Pagado con credito',
            $payment->status === 'paid' && (bool) $payment->movement_id => 'Pagado/vinculado',
            $payment->status === 'paid' => 'Pagado/registrado',
            $overdue => 'Vencido pendiente',
            default => 'Pago planeado',
        };
        $paymentCandidates = $movementCandidatesForPayment($payment);
        $defaultPaidOn = $payment->paid_on?->format('Y-m-d')
            ?? $payment->due_date?->format('Y-m-d')
            ?? now()->toDateString();
        $canActAsUnpaid = in_array($payment->status, ['pending', 'overdue', 'skipped'], true);
        $canLinkMovement = $payment->status !== 'paid' || (! $payment->movement_id && ! $payment->is_credit);
        $canUseCreditPayment = $payment->status !== 'paid' || (! $payment->movement_id && ! $payment->is_credit);
        $linkedInstallment = $payment->creditInstallment;
        $installmentCandidates = $payment->credit_installment_id || $payment->credit_purchase_id
            || ($payment->is_credit && $payment->status === 'paid')
            ? collect()
            : $creditInstallments->filter(function ($installment) use ($payment, $linkedInstallmentIds, $creditInstallmentDue) {
                if (in_array($installment->id, $linkedInstallmentIds, true)
                    || abs((float) $installment->amount - (float) $payment->amount) >= 0.005) {
                    return false;
                }

                if ($payment->status === 'paid' && $payment->movement?->source === 'planned_payment') {
                    return in_array($installment->status, ['pending', 'overdue'], true)
                        && (float) $installment->paid_amount == 0
                        && abs((float) ($creditInstallmentDue[$installment->id] ?? 0) - (float) $payment->amount) < 0.005;
                }

                if (in_array($payment->status, ['pending', 'overdue'], true)
                    && $installment->status === 'paid'
                    && $installment->movement?->source === 'credit_installment') {
                    return abs((float) $installment->paid_amount - (float) $payment->amount) < 0.005;
                }

                return in_array($payment->status, ['pending', 'overdue'], true)
                    && in_array($installment->status, ['pending', 'overdue'], true)
                    && ! $payment->movement_id && ! $installment->movement_id
                    && (float) $payment->paid_amount == 0 && (float) $installment->paid_amount == 0
                    && abs((float) ($creditInstallmentDue[$installment->id] ?? 0) - (float) $payment->amount) < 0.005;
            })->values();
    @endphp
    <div class="modal fade" id="planned-payment-actions-{{ $payment->id }}" tabindex="-1" aria-labelledby="planned-payment-actions-{{ $payment->id }}-label" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="planned-payment-actions-{{ $payment->id }}-label">Acciones de pago</h5>
                        <div class="text-muted small">{{ $payment->name }}</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-3 mb-3">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Monto</span>
                                <span class="fw-semibold">{{ $money($payment->amount) }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Vencimiento</span>
                                <span class="fw-semibold">{{ $payment->due_date?->format('Y-m-d') ?? '-' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Estado</span>
                                <span class="badge {{ $statusClasses[$displayStatus] ?? 'badge-soft-warning' }}">{{ $statusLabels[$displayStatus] ?? 'Pendiente' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Cuenta</span>
                                <span>{{ $payment->account?->name ?? '-' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Categoria</span>
                                <span>{{ $payment->category?->name ?? '-' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Origen</span>
                                <span>{{ $originLabel }}</span>
                            </div>
                            @if (filled($payment->notes))
                                <div class="col-12">
                                    <span class="text-muted small d-block">Notas del plan</span>
                                    <span>{{ $payment->notes }}</span>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if ($linkedInstallment)
                        <div class="border border-success rounded p-3 mb-3">
                            <h6 class="mb-1">Vinculado con mensualidad</h6>
                            <div class="text-muted small mb-2">
                                {{ $linkedInstallment->creditPurchase?->name ?? 'Crédito' }} · {{ $linkedInstallment->installment_number }} / {{ $linkedInstallment->creditPurchase?->months ?? '-' }}.
                                Ambos registros comparten un solo egreso y se cuentan una vez en los totales.
                            </div>
                            <form method="POST" action="{{ route('finance.planned.unlink-installment', $payment) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Desvincular sin borrar el egreso</button>
                            </form>
                        </div>
                    @elseif ($installmentCandidates->isNotEmpty())
                        <form method="POST" action="{{ route('finance.planned.link-installment', $payment) }}" class="border border-info rounded p-3 mb-3">
                            @csrf
                            <h6 class="mb-1">Conciliar con una mensualidad</h6>
                            <div class="text-muted small mb-2">Si este pago y la mensualidad son la misma obligación, vincúlalos. Las cuotas vinculadas se pagan desde Créditos con un solo egreso.</div>
                            <label class="form-label" for="planned-installment-{{ $payment->id }}">Mensualidad</label>
                            <select class="form-select mb-2" id="planned-installment-{{ $payment->id }}" name="credit_installment_id" required>
                                <option value="">Selecciona la mensualidad correcta</option>
                                @foreach ($installmentCandidates as $candidate)
                                    <option value="{{ $candidate->id }}">{{ $candidate->creditPurchase?->name ?? 'Crédito' }} · {{ $candidate->installment_number }} / {{ $candidate->creditPurchase?->months ?? '-' }} · vence {{ $candidate->due_date?->format('Y-m-d') ?? '-' }} · {{ $money($candidate->amount) }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-outline-info">Vincular y conciliar</button>
                        </form>
                    @endif

                    @if ($canActAsUnpaid || $canUseCreditPayment)
                        <div class="row g-3 mb-3">
                            @if ($canActAsUnpaid)
                                <div class="col-lg-6">
                                    <form method="POST" action="{{ route('finance.planned.paid', $payment) }}" class="border rounded p-3 h-100">
                                        @csrf
                                        <label class="form-label">Fecha real de pago</label>
                                        <input type="date" name="paid_on" class="form-control mb-2" value="{{ $defaultPaidOn }}">
                                        <label class="form-label">¿De qué cuenta salió?</label>
                                        <select name="account_id" class="form-select mb-1">
                                            <option value="">Sin cuenta (no afecta cortes)</option>
                                            @foreach ($accounts as $account)
                                                <option value="{{ $account->id }}" @selected($payment->account_id === $account->id)>{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        <small class="text-muted d-block mb-3">Elige la cuenta de donde salió el dinero para que el corte lo cuente.</small>
                                        <button type="submit" class="btn btn-success w-100">
                                            <i data-lucide="check" class="me-1"></i>Marcar como pagado
                                        </button>
                                    </form>
                                </div>
                            @endif
                            @if ($canUseCreditPayment)
                                <div class="col-lg-6">
                                    <form method="POST" action="{{ route('finance.planned.credit-paid', $payment) }}" class="border rounded p-3 h-100">
                                        @csrf
                                        <label class="form-label">Fecha de compra con tarjeta/credito</label>
                                        <input type="date" name="paid_on" class="form-control mb-2" value="{{ $defaultPaidOn }}">
                                        <select name="account_id" class="form-select mb-2">
                                            <option value="">Tarjeta o cuenta de credito</option>
                                            @foreach ($creditAccounts as $account)
                                                <option value="{{ $account->id }}" @selected($payment->account_id === $account->id)>{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        <select name="credit_purchase_id" class="form-select mb-3">
                                            <option value="">Credito existente</option>
                                            @foreach ($creditPurchases as $creditPurchase)
                                                <option value="{{ $creditPurchase->id }}">{{ $creditPurchase->name }}{{ $creditPurchase->account ? ' - ' . $creditPurchase->account->name : '' }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-outline-warning w-100">
                                            <i data-lucide="credit-card" class="me-1"></i>Pagar con tarjeta/credito
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                        @if ($canUseCreditPayment)
                            <div class="border rounded p-3 mb-3">
                                <h6 class="mb-1">Pagar y crear crédito automáticamente</h6>
                                <div class="text-muted small mb-3">
                                    Crea el crédito con este nombre y monto, genera sus mensualidades y deja el pago cubierto. No tienes que crear el crédito antes.
                                </div>
                                <form method="POST" action="{{ route('finance.planned.credit-new', $payment) }}" class="row g-2 align-items-end">
                                    @csrf
                                    <div class="col-md-3">
                                        <label class="form-label">Fecha de compra</label>
                                        <input type="date" name="paid_on" class="form-control" value="{{ $defaultPaidOn }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Tarjeta / crédito</label>
                                        <select name="account_id" class="form-select">
                                            <option value="">Cuenta del pago</option>
                                            @foreach ($creditAccounts as $account)
                                                <option value="{{ $account->id }}" @selected($payment->account_id === $account->id)>{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Meses</label>
                                        <input type="number" name="months" class="form-control" min="1" max="60" value="1">
                                    </div>
                                    <div class="col-md-3">
                                        <button type="submit" class="btn btn-warning w-100">
                                            <i data-lucide="credit-card" class="me-1"></i>Pagar y crear crédito
                                        </button>
                                    </div>
                                </form>
                            </div>
                        @endif
                    @endif

                    @if ($canLinkMovement)
                        <div class="border rounded p-3 mb-3">
                            <div class="d-flex flex-column flex-md-row justify-content-between gap-2 mb-3">
                                <div>
                                    <h6 class="mb-1">Vincular movimiento existente</h6>
                                    <div class="text-muted small">Usa la fecha ya capturada en el movimiento seleccionado.</div>
                                </div>
                                <a href="{{ route('finance.planned.link', $payment) }}" class="btn btn-sm btn-outline-secondary align-self-md-start">
                                    Pantalla completa
                                </a>
                            </div>
                            <div class="list-group">
                                @forelse ($paymentCandidates as $movement)
                                    <div class="list-group-item">
                                        <div class="d-flex flex-column flex-lg-row justify-content-between gap-3">
                                            <div>
                                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                    <span class="fw-semibold">{{ $movement->happened_on?->format('Y-m-d') ?? '-' }}</span>
                                                    @if ($isMatchingAmount($movement, $payment))
                                                        <span class="badge badge-soft-success">Monto coincide</span>
                                                    @endif
                                                </div>
                                                <div>{{ $movement->description }}</div>
                                                <div class="text-muted small">
                                                    {{ $movement->account?->name ?? 'Sin cuenta' }} | {{ $movement->category?->name ?? 'Sin categoria' }}
                                                </div>
                                            </div>
                                            <div class="d-flex flex-column align-items-lg-end gap-2">
                                                <span class="fw-semibold">{{ $money($movement->amount) }}</span>
                                                <form method="POST" action="{{ route('finance.planned.link-movement', $payment) }}">
                                                    @csrf
                                                    <input type="hidden" name="movement_id" value="{{ $movement->id }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-success w-100">
                                                        <i data-lucide="link" class="me-1"></i>Vincular este movimiento
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-muted small">No hay movimientos reales de gasto en este mes.</div>
                                @endforelse
                            </div>
                        </div>
                    @endif

                    @if (in_array($payment->status, ['paid', 'skipped'], true) && ! $linkedInstallment)
                        <div class="border rounded p-3 mb-3">
                            <h6 class="mb-1">Revertir a pendiente</h6>
                            <div class="text-muted small mb-3">
                                ¿Te equivocaste al marcarlo? Regresa el pago a pendiente.
                                @if ($isCreditPaid)
                                    Si el crédito se creó automáticamente desde este pago y no tiene abonos, también se elimina; si era un crédito que ya existía, solo se desvincula.
                                @elseif ($payment->movement_id)
                                    El movimiento de gasto generado se elimina; si vinculaste un movimiento real capturado por ti, solo se desvincula.
                                @endif
                            </div>
                            <form method="POST" action="{{ route('finance.planned.revert', $payment) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-warning w-100">
                                    <i data-lucide="undo-2" class="me-1"></i>{{ $payment->status === 'skipped' ? 'Volver a incluir' : 'Revertir pago' }}
                                </button>
                            </form>
                        </div>
                    @endif

                    <div class="row g-2">
                        @if (in_array($payment->status, ['pending', 'overdue'], true))
                            <div class="col-md-4">
                                <form method="POST" action="{{ route('finance.planned.skip', $payment) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline-secondary w-100">
                                        <i data-lucide="x" class="me-1"></i>Omitir este mes
                                    </button>
                                </form>
                            </div>
                        @endif
                        @if (! $linkedInstallment)
                            <div class="col-md-4">
                                <a href="{{ route('finance.planned.index', ['month' => $monthValue, 'edit' => $payment->id]) }}" class="btn btn-outline-primary w-100">
                                    <i data-lucide="pencil" class="me-1"></i>Editar pago
                                </a>
                            </div>
                            <div class="col-md-4">
                                <form method="POST" action="{{ route('finance.planned.destroy', $payment) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline-danger w-100">
                                        <i data-lucide="trash-2" class="me-1"></i>Eliminar del flujo
                                    </button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endforeach

<nav class="flow-menu" aria-label="Opciones de pagos" hidden>
    <a href="#pagos-del-mes" data-flow-view="list"><i data-lucide="calendar-days"></i>Pagos del mes</a>
    <a href="#nuevo-pago" data-flow-view="new"><i data-lucide="plus"></i>Nuevo pago</a>
    <a href="#copiar-mes" data-flow-view="copy"><i data-lucide="copy"></i>Copiar mes</a>
</nav>

<div class="card flow-copy" id="copiar-mes" tabindex="-1">
    <div class="card-header">
        <h4 class="card-title mb-0">Copiar flujo como plantilla</h4>
    </div>
    <div class="card-body">
        <form method="GET" action="{{ route('finance.planned.copy-preview') }}" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label for="template-source-month" class="form-label">Mes origen</label>
                <input type="month" id="template-source-month" name="source_month" class="form-control" value="{{ $monthValue }}" required>
            </div>
            <div class="col-md-3">
                <label for="template-target-month" class="form-label">Copiar a</label>
                <input type="month" id="template-target-month" name="target_month" class="form-control" value="{{ $nextMonthValue }}" required>
            </div>
            <div class="col-md-6 d-flex justify-content-end">
                <button type="submit" class="btn btn-outline-primary">
                    <i data-lucide="clipboard-list" class="me-1"></i>Revisar plantilla
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card flow-new" id="nuevo-pago" tabindex="-1">
    <div class="card-header">
        <h4 class="card-title mb-0">Nuevo pago planeado</h4>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('finance.planned.store') }}" class="needs-validation" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-md-2">
                    <label class="form-label" for="flow-period_month">Mes</label>
                    <input id="flow-period_month" type="month" name="period_month" class="form-control" value="{{ old('period_month', $monthValue) }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="flow-due_date">Vence</label>
                    <input id="flow-due_date" type="date" name="due_date" class="form-control" value="{{ old('due_date') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="flow-name">Pago</label>
                    <input id="flow-name" type="text" name="name" class="form-control" value="{{ old('name') }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="flow-amount">Monto</label>
                    <input id="flow-amount" type="number" name="amount" class="form-control" step="0.01" min="0.01" value="{{ old('amount') }}" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="flow-account_id">Cuenta</label>
                    <select id="flow-account_id" name="account_id" class="form-select">
                        <option value="">-</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}">{{ $account->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="flow-category_id">Categoría</label>
                    <select id="flow-category_id" name="category_id" class="form-select">
                        <option value="">-</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="flow-person_id">Persona</label>
                    <select id="flow-person_id" name="person_id" class="form-select">
                        <option value="">-</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="flow-notes">Notas</label>
                    <input id="flow-notes" type="text" name="notes" class="form-control" value="{{ old('notes') }}">
                </div>
                <div class="col-md-3">
                    <div class="form-check mt-md-4 pt-md-2">
                        <input class="form-check-input" type="checkbox" name="is_automatic_charge" value="1" id="planned-is-automatic-charge" @checked((bool) old('is_automatic_charge'))>
                        <label class="form-check-label" for="planned-is-automatic-charge">Cobro automático</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-check mt-md-4 pt-md-2">
                        <input class="form-check-input" type="checkbox" name="is_forced_charge_window" value="1" id="planned-is-forced-charge-window" @checked((bool) old('is_forced_charge_window'))>
                        <label class="form-check-label" for="planned-is-forced-charge-window">Fecha forzosa / no sugerir pago anticipado</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="flow-charge_window_before_days">Días antes en que puede cobrarse</label>
                    <input id="flow-charge_window_before_days" type="number" name="charge_window_before_days" class="form-control" min="0" max="7" value="{{ old('charge_window_before_days', 0) }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="flow-charge_window_after_days">Días después en que puede cobrarse</label>
                    <input id="flow-charge_window_after_days" type="number" name="charge_window_after_days" class="form-control" min="0" max="7" value="{{ old('charge_window_after_days', 0) }}">
                </div>
                <div class="col-12">
                    <div class="text-muted small">Ejemplo: si vence el día 10 y colocas 1 antes y 1 después, el sistema considerará que puede cobrarse del día 9 al 11.</div>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="plus" class="me-1"></i>Agregar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card flow-list" id="pagos-del-mes" tabindex="-1">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4 class="card-title mb-0">Pagos del mes</h4>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="text-muted small"><i data-lucide="filter" class="me-1"></i>Estado:</span>
            <button type="button" class="btn btn-sm btn-outline-warning" data-planned-filter="pending">Pendiente</button>
            <button type="button" class="btn btn-sm btn-outline-success" data-planned-filter="paid">Pagado</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-planned-filter="all">Todos</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-planned-filter="skipped">Omitidos</button>
        </div>
    </div>
    <div class="card-body p-0">
        <p class="text-muted small px-3 pt-3 mb-0">Las mensualidades de Créditos aparecen abajo automáticamente. Registra su pago desde Créditos; los pagos planeados vinculados se muestran como una sola obligación.</p>
        <div class="border-bottom p-3 flow-creditors">
            <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                <div>
                    <h5 class="mb-1">A quien se le debe este mes</h5>
                    <div class="text-muted small">Mensualidades de credito pendientes del mes seleccionado.</div>
                </div>
                <span class="badge badge-soft-primary align-self-lg-start">
                    Total creditos: {{ $money($creditInstallmentSummaries->sum('amount')) }}
                </span>
            </div>

            @if ($creditInstallmentSummaries->isNotEmpty())
                <div class="row g-2">
                    @foreach ($creditInstallmentSummaries as $summary)
                        <div class="col-xl-3 col-lg-4 col-md-6">
                            <div class="border rounded p-3 h-100" style="border-left: 4px solid {{ $summary['color'] }} !important;">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <div class="text-muted small">Le debes a</div>
                                        <div class="fw-semibold">{{ $summary['name'] }}</div>
                                    </div>
                                    <span class="badge badge-soft-secondary">
                                        {{ $summary['count'] }} {{ $summary['count'] === 1 ? 'mensualidad' : 'mensualidades' }}
                                    </span>
                                </div>
                                <div class="h4 fw-semibold mb-1">{{ $money($summary['amount']) }}</div>
                                <div class="text-muted small">
                                    {{ $summary['next_due_date'] ? 'Proximo vence ' . $summary['next_due_date']->format('Y-m-d') : 'Sin fecha de vencimiento' }}
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-muted small">Sin deuda de creditos pendiente para este mes.</div>
            @endif
        </div>
        <div class="border-bottom p-3 flow-bulk">
            <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-3">
                <div>
                    <h5 class="mb-1">Acciones masivas</h5>
                    <div class="text-muted small">
                        Usa esto para marcar varios pagos como cobros automáticos, por ejemplo suscripciones que se cobran solas entre un día antes y un día después.
                    </div>
                    <div class="text-muted small">
                        Esta acción no paga nada ni crea movimientos. Solo cambia cómo el Planificador interpreta estos pagos.
                    </div>
                </div>
                <span class="badge badge-soft-info align-self-lg-start" data-bulk-planned-selected-count>0 seleccionados</span>
            </div>
            <form method="POST" action="{{ route('finance.planned.bulk-automatic-charge') }}" class="row g-2 align-items-end" data-bulk-planned-form>
                @csrf
                <input type="hidden" name="month" value="{{ $monthValue }}">
                <div data-bulk-planned-ids></div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Acción</label>
                    <select name="bulk_action" class="form-select" required>
                        <option value="set_forced_automatic">Marcar como cobro automático con ventana forzosa</option>
                        <option value="set_automatic_only">Marcar solo como cobro automático</option>
                        <option value="clear_automatic">Quitar cobro automático</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-3">
                    <label class="form-label">Días antes</label>
                    <input type="number" name="charge_window_before_days" class="form-control" min="0" max="7" value="1">
                </div>
                <div class="col-lg-2 col-md-3">
                    <label class="form-label">Días después</label>
                    <input type="number" name="charge_window_after_days" class="form-control" min="0" max="7" value="1">
                </div>
                <div class="col-lg-3 col-md-6">
                    <div class="form-check mt-lg-4 pt-lg-2">
                        <input class="form-check-input" type="checkbox" id="planned-bulk-select-visible" data-bulk-planned-select-visible>
                        <label class="form-check-label" for="planned-bulk-select-visible">Seleccionar todos los pagos visibles</label>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 text-lg-end">
                    <button type="submit" class="btn btn-outline-primary w-100">
                        <i data-lucide="settings-2" class="me-1"></i>Aplicar
                    </button>
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 44px">
                            <input class="form-check-input" type="checkbox" aria-label="Seleccionar todos los pagos visibles" data-bulk-planned-select-visible>
                        </th>
                        <th>Vence</th>
                        <th>Pago</th>
                        <th>Categoría</th>
                        <th class="text-end">Monto</th>
                        <th class="text-end">Pagado</th>
                        <th>Pronto pago</th>
                        <th>Estado</th>
                        <th>Origen</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($payments as $payment)
                        @php
                            $linkedInstallment = $payment->creditInstallment;
                            $isCreditPaid = $payment->status === 'paid' && (bool) $payment->is_credit;
                            $linkedCredit = $payment->creditPurchase;
                            $isForcedChargeWindow = $payment->hasForcedChargeWindow();
                            $chargeWindowStart = $payment->chargeWindowStart();
                            $chargeWindowEnd = $payment->chargeWindowEnd();
                            $overdue = in_array($payment->status, ['pending', 'overdue'], true)
                                && (
                                    $payment->status === 'overdue'
                                    || ($isForcedChargeWindow
                                        ? $payment->isAfterChargeWindow(today()->startOfDay())
                                        : ($payment->due_date && $payment->due_date->copy()->startOfDay()->lt(today()->startOfDay())))
                                );
                            $displayStatus = $overdue ? 'overdue' : $payment->status;
                            $originLabel = match (true) {
                                $isCreditPaid && $linkedCredit => 'Pagado con credito: ' . $linkedCredit->name,
                                $isCreditPaid => 'Pagado con credito',
                                $payment->status === 'paid' && (bool) $payment->movement_id => 'Pagado/vinculado',
                                $payment->status === 'paid' => 'Pagado/registrado',
                                $overdue => 'Vencido pendiente',
                                default => 'Pago planeado',
                            };
                            $originClass = match (true) {
                                $isCreditPaid => 'badge-soft-warning',
                                $payment->status === 'paid' => 'badge-soft-success',
                                $overdue => 'badge-soft-danger',
                                default => 'badge-soft-primary',
                            };
                        @endphp
                        <tr id="planned-payment-{{ $payment->id }}" tabindex="-1" data-planned-row data-bulk-planned-payment-row data-status="{{ $filterStatus($displayStatus) }}" @if ($filterStatus($displayStatus) !== $initialFilter) hidden @endif>
                            <td data-flow-label="Elegir">
                                <input class="form-check-input" type="checkbox" value="{{ $payment->id }}" aria-label="Seleccionar {{ $payment->name }}" data-bulk-planned-payment-checkbox>
                            </td>
                            <td data-flow-label="Vence">{{ $payment->due_date?->format('Y-m-d') ?? '-' }}</td>
                            <td data-flow-label="Pago">
                                {{ $payment->name }}
                                @if ($linkedInstallment)
                                    <span class="badge badge-soft-info ms-1">Misma mensualidad; se cuenta una vez</span>
                                @endif
                                @if ($payment->is_san_juan)
                                    <span class="badge badge-soft-danger ms-1">SNJ</span>
                                @endif
                                @if ($payment->is_automatic_charge)
                                    <span class="badge badge-soft-info ms-1">Cobro automático</span>
                                @endif
                                @if ($isCreditPaid)
                                    <span class="badge badge-soft-warning ms-1">Tarjeta</span>
                                    <div class="text-muted small">
                                        {{ $payment->account?->name ? 'Tarjeta: ' . $payment->account->name : 'Tarjeta sin cuenta asignada' }}
                                        @if ($linkedCredit)
                                            | Credito: {{ $linkedCredit->name }}
                                        @endif
                                    </div>
                                @endif
                                @if ($payment->hasForcedChargeWindow() && $chargeWindowStart && $chargeWindowEnd)
                                    <div class="text-muted small">Ventana: {{ $chargeWindowStart->format('Y-m-d') }} a {{ $chargeWindowEnd->format('Y-m-d') }}</div>
                                @endif
                            </td>
                            <td data-flow-label="Categoría">{{ $payment->category?->name ?? '-' }}</td>
                            <td data-flow-label="Monto" class="text-end">{{ $money($payment->amount) }}</td>
                            <td data-flow-label="Pagado" class="text-end">{{ $money($payment->paid_amount) }}</td>
                            <td data-flow-label="Pronto pago">
                                @if ($displayStatus === 'skipped')
                                    <span class="text-muted">—</span>
                                @else
                                    <span class="badge {{ \App\Support\FinanceLabels::dueBadgeClass($payment->due_date, $displayStatus) }}">
                                        {{ \App\Support\FinanceLabels::dueLabel($payment->due_date, $displayStatus) }}
                                    </span>
                                @endif
                            </td>
                            <td data-flow-label="Estado">
                                <span class="badge {{ $statusClasses[$displayStatus] ?? 'badge-soft-warning' }}">
                                    {{ $statusLabels[$displayStatus] ?? 'Pendiente' }}
                                </span>
                            </td>
                            <td data-flow-label="Origen">
                                <span class="badge {{ $originClass }}">{{ $originLabel }}</span>
                            </td>
                            <td data-flow-label="Acciones" class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary w-100" style="min-width: 118px" data-bs-toggle="modal" data-bs-target="#planned-payment-actions-{{ $payment->id }}">
                                    <i data-lucide="list-checks" class="me-1"></i>Acciones
                                </button>
                            </td>
                        </tr>
                        @if ($editPaymentId === $payment->id)
                            <tr data-planned-row data-status="{{ $filterStatus($displayStatus) }}">
                                <td colspan="10" class="bg-light-subtle">
                                    <form method="POST" action="{{ route('finance.planned.update', $payment) }}" class="p-2">
                                        @csrf
                                        @method('PUT')
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-2">
                                                <label class="form-label">Vence</label>
                                                <input type="date" name="due_date" class="form-control form-control-sm" value="{{ old('due_date', $payment->due_date?->format('Y-m-d')) }}">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Pago</label>
                                                <input type="text" name="name" class="form-control form-control-sm" value="{{ old('name', $payment->name) }}" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">Monto</label>
                                                <input type="number" name="amount" class="form-control form-control-sm" step="0.01" min="0.01" value="{{ old('amount', $payment->amount) }}" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label">Cuenta</label>
                                                <select name="account_id" class="form-select form-select-sm">
                                                    <option value="">-</option>
                                                    @foreach ($accounts as $account)
                                                        <option value="{{ $account->id }}" @selected((string) old('account_id', $payment->account_id) === (string) $account->id)>{{ $account->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Categoría</label>
                                                <select name="category_id" class="form-select form-select-sm">
                                                    <option value="">-</option>
                                                    @foreach ($categories as $category)
                                                        <option value="{{ $category->id }}" @selected((string) old('category_id', $payment->category_id) === (string) $category->id)>{{ $category->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Persona</label>
                                                <select name="person_id" class="form-select form-select-sm">
                                                    <option value="">-</option>
                                                    @foreach ($people as $person)
                                                        <option value="{{ $person->id }}" @selected((string) old('person_id', $payment->person_id) === (string) $person->id)>{{ $person->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">Notas</label>
                                                <input type="text" name="notes" class="form-control form-control-sm" value="{{ old('notes', $payment->notes) }}">
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-check mt-md-4 pt-md-2">
                                                    <input class="form-check-input" type="checkbox" name="is_automatic_charge" value="1" id="planned-edit-is-automatic-charge-{{ $payment->id }}" @checked((bool) old('is_automatic_charge', $payment->is_automatic_charge))>
                                                    <label class="form-check-label" for="planned-edit-is-automatic-charge-{{ $payment->id }}">Cobro automático</label>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-check mt-md-4 pt-md-2">
                                                    <input class="form-check-input" type="checkbox" name="is_forced_charge_window" value="1" id="planned-edit-is-forced-charge-window-{{ $payment->id }}" @checked((bool) old('is_forced_charge_window', $payment->is_forced_charge_window))>
                                                    <label class="form-check-label" for="planned-edit-is-forced-charge-window-{{ $payment->id }}">Fecha forzosa / no sugerir pago anticipado</label>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Días antes en que puede cobrarse</label>
                                                <input type="number" name="charge_window_before_days" class="form-control form-control-sm" min="0" max="7" value="{{ old('charge_window_before_days', $payment->charge_window_before_days) }}">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label">Días después en que puede cobrarse</label>
                                                <input type="number" name="charge_window_after_days" class="form-control form-control-sm" min="0" max="7" value="{{ old('charge_window_after_days', $payment->charge_window_after_days) }}">
                                            </div>
                                            <div class="col-12">
                                                <div class="text-muted small">Ejemplo: si vence el día 10 y colocas 1 antes y 1 después, el sistema considerará que puede cobrarse del día 9 al 11.</div>
                                            </div>
                                            <div class="col-md-3 d-flex gap-2 justify-content-md-end">
                                                <a href="{{ route('finance.planned.index', ['month' => $monthValue]) }}" class="btn btn-sm btn-outline-secondary">Cancelar</a>
                                                <button type="submit" class="btn btn-sm btn-primary">
                                                    <i data-lucide="save" class="me-1"></i>Guardar
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">Sin pagos planeados</td>
                        </tr>
                    @endforelse
                    @if ($payments->isNotEmpty())
                        <tr data-planned-empty hidden>
                            <td colspan="10" class="text-center text-muted py-4">Sin pagos para este filtro</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card flow-credit" id="mensualidades" tabindex="-1">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h4 class="card-title mb-0">Mensualidades de créditos</h4>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="text-muted small"><i data-lucide="filter" class="me-1"></i>Estado:</span>
            <button type="button" class="btn btn-sm btn-outline-warning" data-planned-filter="pending">Pendiente</button>
            <button type="button" class="btn btn-sm btn-outline-success" data-planned-filter="paid">Pagado</button>
            <button type="button" class="btn btn-sm btn-outline-primary" data-planned-filter="all">Todos</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-planned-filter="skipped">Omitidos</button>
            <a href="{{ route('finance.credits.index') }}" class="btn btn-sm btn-outline-primary">
                <i data-lucide="credit-card" class="me-1"></i>Créditos
            </a>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Vence</th>
                        <th>Crédito</th>
                        <th>Mensualidad</th>
                        <th>Categoría</th>
                        <th class="text-end">Monto</th>
                        <th>Pronto pago</th>
                        <th>Estado</th>
                        <th>Origen</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($creditInstallments as $installment)
                        @php
                            $credit = $installment->creditPurchase;
                            $plannedDue = $installment->plannedPaymentDate();
                            $effectiveDue = $installment->effectiveDueDate();
                            $overdue = in_array($installment->status, ['pending', 'overdue'], true)
                                && (
                                    $installment->status === 'overdue'
                                    || ($effectiveDue && $effectiveDue->copy()->startOfDay()->lt(today()->startOfDay()))
                                );
                            $displayStatus = $overdue ? 'overdue' : $installment->status;
                            $originLabel = match (true) {
                                $installment->status === 'paid' && (bool) $installment->movement_id => 'Pagado/vinculado',
                                $installment->status === 'paid' => 'Pagado/registrado',
                                $overdue => 'Crédito vencido',
                                default => 'Crédito',
                            };
                            $originClass = match (true) {
                                $installment->status === 'paid' => 'badge-soft-success',
                                $overdue => 'badge-soft-danger',
                                default => 'badge-soft-primary',
                            };
                        @endphp
                        <tr data-planned-row data-status="{{ $filterStatus($displayStatus) }}" @if ($filterStatus($displayStatus) !== $initialFilter) hidden @endif>
                            <td data-flow-label="Vence">{{ $effectiveDue?->format('Y-m-d') ?? '-' }}</td>
                            <td data-flow-label="Crédito">{{ $credit?->name ?? '-' }}
                                @if ($plannedDue)
                                    <small class="d-block text-muted">Pago previsto {{ $plannedDue->format('Y-m-d') }} · cuota vence {{ $installment->due_date?->format('Y-m-d') ?? '-' }}</small>
                                @endif
                            </td>
                            <td data-flow-label="Mensualidad">{{ $installment->installment_number }} / {{ $credit?->months ?? '-' }}</td>
                            <td data-flow-label="Categoría">{{ $credit?->category?->name ?? '-' }}</td>
                            <td data-flow-label="Monto" class="text-end">
                                {{ $money($installment->amount) }}
                                @php $installmentDue = (float) ($creditInstallmentDue[$installment->id] ?? 0); @endphp
                                @if (in_array($installment->status, ['pending', 'overdue'], true) && $installmentDue < (float) $installment->amount - 0.005)
                                    <small class="d-block text-info">Falta {{ $money($installmentDue) }} (abonos libres aplicados)</small>
                                @endif
                            </td>
                            <td data-flow-label="Pronto pago">
                                @if ($displayStatus === 'skipped')
                                    <span class="text-muted">—</span>
                                @else
                                    <span class="badge {{ \App\Support\FinanceLabels::dueBadgeClass($effectiveDue, $displayStatus) }}">
                                        {{ \App\Support\FinanceLabels::dueLabel($effectiveDue, $displayStatus) }}
                                    </span>
                                @endif
                            </td>
                            <td data-flow-label="Estado">
                                <span class="badge {{ $statusClasses[$displayStatus] ?? 'badge-soft-warning' }}">
                                    {{ $statusLabels[$displayStatus] ?? 'Pendiente' }}
                                </span>
                            </td>
                            <td data-flow-label="Origen">
                                <span class="badge {{ $originClass }}">{{ $originLabel }}</span>
                            </td>
                            <td data-flow-label="Acciones" class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-primary w-100" style="min-width: 118px" data-bs-toggle="modal" data-bs-target="#credit-installment-actions-{{ $installment->id }}">
                                    <i data-lucide="list-checks" class="me-1"></i>Acciones
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Sin mensualidades de créditos</td>
                        </tr>
                    @endforelse
                    @if ($creditInstallments->isNotEmpty())
                        <tr data-planned-empty hidden>
                            <td colspan="9" class="text-center text-muted py-4">Sin mensualidades para este filtro</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</div>

@foreach ($creditInstallments as $installment)
    @php
        $credit = $installment->creditPurchase;
        $possiblePlannedPayment = $payments->first(fn ($planned) => ! $planned->credit_installment_id
            && $planned->status === 'paid'
            && $planned->movement?->source === 'planned_payment'
            && $planned->period_month?->isSameMonth($installment->period_month)
            && abs((float) $planned->amount - (float) $installment->amount) < 0.005);
        $plannedDue = $installment->plannedPaymentDate();
        $effectiveDue = $installment->effectiveDueDate();
        $overdue = in_array($installment->status, ['pending', 'overdue'], true)
            && (
                $installment->status === 'overdue'
                || ($effectiveDue && $effectiveDue->copy()->startOfDay()->lt(today()->startOfDay()))
            );
        $displayStatus = $overdue ? 'overdue' : $installment->status;
        $originLabel = match (true) {
            $installment->status === 'paid' && (bool) $installment->movement_id => 'Pagado/vinculado',
            $installment->status === 'paid' => 'Pagado/registrado',
            $overdue => 'Credito vencido',
            default => 'Credito',
        };
    @endphp
    <div class="modal fade" id="credit-installment-actions-{{ $installment->id }}" tabindex="-1" aria-labelledby="credit-installment-actions-{{ $installment->id }}-label" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="credit-installment-actions-{{ $installment->id }}-label">Acciones de mensualidad</h5>
                        <div class="text-muted small">{{ $credit?->name ?? 'Credito' }} - {{ $installment->installment_number }} / {{ $credit?->months ?? '-' }}</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="border rounded p-3 mb-3">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Monto</span>
                                <span class="fw-semibold">{{ $money($installment->amount) }}</span>
                                @php $installmentDue = (float) ($creditInstallmentDue[$installment->id] ?? 0); @endphp
                                @if (in_array($installment->status, ['pending', 'overdue'], true) && $installmentDue < (float) $installment->amount - 0.005)
                                    <small class="d-block text-info">Falta {{ $money($installmentDue) }}</small>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Vencimiento</span>
                                <span class="fw-semibold">{{ $installment->due_date?->format('Y-m-d') ?? '-' }}</span>
                                @if ($plannedDue)
                                    <small class="d-block text-info">Pago previsto {{ $plannedDue->format('Y-m-d') }}</small>
                                @endif
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Estado</span>
                                <span class="badge {{ $statusClasses[$displayStatus] ?? 'badge-soft-warning' }}">{{ $statusLabels[$displayStatus] ?? 'Pendiente' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Cuenta</span>
                                <span>{{ $credit?->account?->name ?? '-' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Categoria</span>
                                <span>{{ $credit?->category?->name ?? '-' }}</span>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted small d-block">Origen</span>
                                <span>{{ $originLabel }}</span>
                            </div>
                        </div>
                    </div>

                    @if (in_array($installment->status, ['pending', 'overdue'], true))
                        @if ($possiblePlannedPayment)
                            <div class="alert alert-info mb-3">
                                Posible pago ya registrado en Flujo planeado: <strong>{{ $possiblePlannedPayment->name }}</strong> ({{ $money($possiblePlannedPayment->amount) }}).
                                Antes de crear otro egreso, abre las acciones de ese pago y usa “Conciliar con una mensualidad” si corresponde a esta cuota.
                            </div>
                        @endif
                        <p class="text-muted small">Esta cuota se paga en Créditos. Al pagarla, Flujo planeado se actualiza automáticamente.</p>
                    @elseif ($installment->status === 'paid')
                        <div class="alert alert-success mb-3">
                            Esta mensualidad ya está marcada como pagada.
                        </div>
                    @endif

                    <a href="{{ route('finance.credits.index') }}#credit-{{ $credit?->id }}" class="btn btn-outline-primary w-100">
                        <i data-lucide="credit-card" class="me-1"></i>{{ in_array($installment->status, ['pending', 'overdue'], true) ? 'Pagar en Créditos' : 'Ver en Créditos' }}
                    </a>
                </div>
            </div>
        </div>
    </div>
@endforeach
</div>
@endsection

@section('scripts')
<script>
    (function () {
        var rows = Array.prototype.slice.call(document.querySelectorAll('[data-planned-row]'));
        var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-planned-filter]'));
        var emptyRows = Array.prototype.slice.call(document.querySelectorAll('[data-planned-empty]'));

        if (rows.length === 0 || buttons.length === 0) {
            return;
        }

        var paymentRows = Array.prototype.slice.call(document.querySelectorAll('[data-bulk-planned-payment-row]'));
        var paymentCheckboxes = Array.prototype.slice.call(document.querySelectorAll('[data-bulk-planned-payment-checkbox]'));
        var selectVisibleCheckboxes = Array.prototype.slice.call(document.querySelectorAll('[data-bulk-planned-select-visible]'));
        var selectedCount = document.querySelector('[data-bulk-planned-selected-count]');
        var bulkForm = document.querySelector('[data-bulk-planned-form]');
        var bulkIdsContainer = document.querySelector('[data-bulk-planned-ids]');

        function visiblePaymentCheckboxes() {
            return paymentRows
                .filter(function (row) {
                    return !row.hidden;
                })
                .map(function (row) {
                    return row.querySelector('[data-bulk-planned-payment-checkbox]');
                })
                .filter(Boolean);
        }

        function updateBulkState() {
            var checked = paymentCheckboxes.filter(function (checkbox) {
                return checkbox.checked;
            });
            var visible = visiblePaymentCheckboxes();
            var checkedVisible = visible.filter(function (checkbox) {
                return checkbox.checked;
            });
            var allVisibleChecked = visible.length > 0 && checkedVisible.length === visible.length;

            if (selectedCount) {
                selectedCount.textContent = checked.length + (checked.length === 1 ? ' seleccionado' : ' seleccionados');
            }

            selectVisibleCheckboxes.forEach(function (checkbox) {
                checkbox.checked = allVisibleChecked;
                checkbox.disabled = visible.length === 0;
                checkbox.indeterminate = checkedVisible.length > 0 && checkedVisible.length < visible.length;
            });
        }

        function applyFilter(filter) {
            rows.forEach(function (row) {
                row.hidden = filter !== 'all' && row.getAttribute('data-status') !== filter;
                var checkbox = row.querySelector('[data-bulk-planned-payment-checkbox]');
                if (row.hidden && checkbox) checkbox.checked = false;
            });
            emptyRows.forEach(function (row) {
                row.hidden = Boolean(row.parentElement.querySelector('[data-planned-row]:not([hidden])'));
            });

            buttons.forEach(function (btn) {
                var active = btn.getAttribute('data-planned-filter') === filter;
                btn.classList.toggle('active', active);
                btn.setAttribute('aria-pressed', active);
            });

            updateBulkState();
        }

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                applyFilter(btn.getAttribute('data-planned-filter'));
            });
        });

        paymentCheckboxes.forEach(function (checkbox) {
            checkbox.addEventListener('change', updateBulkState);
        });

        selectVisibleCheckboxes.forEach(function (checkbox) {
            checkbox.addEventListener('change', function () {
                visiblePaymentCheckboxes().forEach(function (paymentCheckbox) {
                    paymentCheckbox.checked = checkbox.checked;
                });

                updateBulkState();
            });
        });

        if (bulkForm && bulkIdsContainer) {
            bulkForm.addEventListener('submit', function (event) {
                bulkIdsContainer.innerHTML = '';

                var checked = paymentCheckboxes.filter(function (checkbox) {
                    return checkbox.checked;
                });

                if (checked.length === 0) {
                    event.preventDefault();
                    window.alert('Selecciona al menos un pago planeado.');
                    return;
                }

                checked.forEach(function (checkbox) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = checkbox.value;
                    bulkIdsContainer.appendChild(input);
                });
            });
        }

        applyFilter(@js($initialFilter));
    })();
</script>
@endsection
