@extends('layouts.vertical', ['title' => 'Vincular ingreso'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $received = (float) $income->received_amount;
    $remaining = max(0, (float) $income->amount - $received);
    $linkedPayments = $income->payments->whereNotNull('movement_id')->keyBy('movement_id');
    $status = match ($income->status) {
        'received' => 'Recibido',
        'partial' => 'Parcial',
        'skipped' => 'No recibido',
        'overdue' => 'Vencido',
        default => 'Pendiente',
    };
@endphp

@include('finance.partials.flash')

<div class="finance-flow-review">
<header class="review-heading row align-items-center mb-3">
    <div class="col-md-6">
        <h1 class="h4 mb-0 fw-semibold">Vincular abonos al ingreso esperado</h1>
        <p class="review-month text-muted mb-0 review-exclusive" hidden>
            {{ $income->period_month->locale('es')->isoFormat('MMMM [de] YYYY') }}
        </p>
    </div>
    <div class="col-md-6 text-md-end">
        <a href="{{ route('finance.expected-incomes.index', ['month' => $monthValue]) }}" class="btn btn-outline-primary">
            <i data-lucide="arrow-left" class="me-1" aria-hidden="true"></i>Regresar
        </a>
    </div>
</header>

<div class="card review-overview">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">{{ $income->name }}</h2>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-xl-3 col-md-6">
                <p class="text-muted mb-1">Fecha esperada</p>
                <strong>{{ $income->due_date?->format('Y-m-d') ?? '-' }}</strong>
            </div>
            <div class="col-xl-3 col-md-6">
                <p class="text-muted mb-1">Monto esperado</p>
                <strong>{{ $money($income->amount) }}</strong>
            </div>
            <div class="col-xl-3 col-md-6">
                <p class="text-muted mb-1">Recibido acumulado</p>
                <strong class="text-success">{{ $money($received) }}</strong>
            </div>
            <div class="col-xl-3 col-md-6 review-key">
                <p class="text-muted mb-1">Saldo pendiente</p>
                <strong class="{{ $remaining > 0 ? 'text-warning' : 'text-success' }}">{{ $money($remaining) }}</strong>
            </div>
            <div class="col-xl-3 col-md-6">
                <p class="text-muted mb-1">Categoría</p>
                <strong>{{ $income->category?->name ?? '-' }}</strong>
            </div>
            <div class="col-xl-3 col-md-6">
                <p class="text-muted mb-1">Estado</p>
                <span class="badge {{ $income->status === 'received' ? 'badge-soft-success' : ($income->status === 'partial' ? 'badge-soft-primary' : 'badge-soft-warning') }}">
                    {{ $status }}
                </span>
                @if ($income->payments->isNotEmpty())
                    <span class="badge badge-soft-primary ms-1">{{ $income->payments->count() }} {{ $income->payments->count() === 1 ? 'abono' : 'abonos' }}</span>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($income->payments->isNotEmpty())
    <div class="card review-linked">
        <div class="card-header">
            <h2 id="flow-linked" class="h4 card-title mb-0">Abonos ligados</h2>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm mb-0" aria-labelledby="flow-linked">
                    <thead>
                        <tr>
                            <th scope="col">Fecha</th>
                            <th scope="col">Movimiento</th>
                            <th scope="col" class="text-end">Aplicado</th>
                            <th scope="col" class="text-end"><span class="visually-hidden">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($income->payments as $payment)
                            <tr>
                                <td class="review-date">{{ $payment->paid_on?->format('Y-m-d') ?? '-' }}</td>
                                <td class="review-title">
                                    {{ $payment->movement?->description ?? 'Marcado como registrado' }}
                                    @if ($payment->notes)
                                        <div class="text-muted small">{{ $payment->notes }}</div>
                                    @endif
                                </td>
                                <td class="text-end text-success review-amount">{{ $money($payment->amount_applied) }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('finance.expected-incomes.payments.destroy', $payment) }}" onsubmit="return confirm('¿Desligar este abono del ingreso esperado?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-link text-danger p-0" aria-label="Desligar abono por {{ $money($payment->amount_applied) }} del {{ $payment->paid_on?->format('d/m/Y') }}">
                                            <i data-lucide="unlink" aria-hidden="true"></i><span class="review-exclusive" hidden>Desligar</span>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif

<div class="card review-candidates">
    <div class="card-header">
        <h2 id="flow-candidates" class="h4 card-title mb-0">Movimientos de ingreso del mes</h2>
        <p class="review-exclusive text-muted mt-1 mb-0" hidden>
            Elige un ingreso existente y ajusta cuánto aplicar como abono. El movimiento original se conserva.
        </p>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" aria-labelledby="flow-candidates">
                <thead>
                    <tr>
                        <th scope="col">Fecha</th>
                        <th scope="col">Descripción</th>
                        <th scope="col">Cuenta</th>
                        <th scope="col">Categoría</th>
                        <th scope="col">Persona</th>
                        <th scope="col" class="text-end">Monto</th>
                        <th scope="col" class="text-end">Aplicar</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $movement)
                        @php
                            $sameAmount = abs((float) $movement->amount - (float) $income->amount) <= 0.01;
                            $linked = $linkedPayments->get($movement->id);
                            $alreadyLinked = $linked !== null;
                            $available = max(0, round((float) $movement->amount - (float) $movement->applied_amount, 2));
                            $canApply = ! $alreadyLinked && $available > 0;
                            $defaultApplied = $linked?->amount_applied ?? min($available, $remaining > 0 ? $remaining : $available);
                            $retry = $canApply && is_scalar(old('movement_id')) && (string) old('movement_id') === (string) $movement->id;
                            $amountApplied = $retry ? old('amount_applied', $defaultApplied) : $defaultApplied;
                        @endphp
                        <tr data-flow-movement="{{ $movement->id }}">
                            <td class="review-date">{{ $movement->happened_on->format('Y-m-d') }}</td>
                            <td class="review-title">
                                {{ $movement->description }}
                                @if ($sameAmount && $available === (float) $movement->amount)
                                    <span class="badge badge-soft-success ms-1">Monto coincide</span>
                                @endif
                                @if ($movement->is_rent)
                                    <span class="badge badge-soft-success ms-1">Renta</span>
                                @endif
                                @if ($alreadyLinked)
                                    <span class="badge badge-soft-primary ms-1">Ya ligado</span>
                                @elseif (! $canApply)
                                    <span class="badge badge-soft-secondary ms-1">Sin saldo disponible</span>
                                @elseif ($movement->applied_amount > 0)
                                    <small class="d-block text-muted mt-1">Disponible para aplicar · {{ $money($available) }}</small>
                                @endif
                            </td>
                            <td class="review-field"><span hidden>Cuenta</span>{{ $movement->account?->name ?? '-' }}</td>
                            <td class="review-field"><span hidden>Categoría</span>{{ $movement->category?->name ?? '-' }}</td>
                            <td class="review-field"><span hidden>Persona</span>{{ $movement->person?->name ?? '-' }}</td>
                            <td class="text-end text-success review-amount">{{ $money($movement->amount) }}</td>
                            <td class="text-end review-action">
                                <form method="POST" action="{{ route('finance.expected-incomes.link-movement', $income) }}" class="d-flex justify-content-end gap-1">
                                    @csrf
                                    <input type="hidden" name="movement_id" value="{{ $movement->id }}">
                                    <input type="number" name="amount_applied" class="form-control form-control-sm text-end" style="max-width: 120px"
                                        inputmode="decimal" step="0.01" min="0.01" max="{{ $available }}"
                                        value="{{ is_scalar($amountApplied) ? $amountApplied : '' }}" title="Monto a aplicar"
                                        aria-label="Monto a aplicar de {{ $movement->description }}"
                                        @if ($retry && $errors->has('amount_applied')) aria-invalid="true" @endif
                                        @disabled(! $canApply)>
                                    <button type="submit" class="btn btn-sm btn-success" aria-label="Aplicar abono de {{ $movement->description }}" @disabled(! $canApply)>
                                        <i data-lucide="link" class="me-1" aria-hidden="true"></i>Aplicar abono
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Sin movimientos de ingreso para vincular</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
@endsection
