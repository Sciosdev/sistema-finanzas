@extends('layouts.vertical', ['title' => 'Vincular pago'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $hasLink = $payment->credit_installment_id || $payment->movement_id || $payment->credit_purchase_id;
    $status = match ($payment->status) {
        'paid' => 'Pagado',
        'skipped' => 'Omitido',
        'overdue' => 'Vencido',
        default => 'Pendiente',
    };
@endphp

@include('finance.partials.flash')

<div class="finance-flow-review">
<header class="review-heading row align-items-center mb-3">
    <div class="col-md-6">
        <h1 class="h4 mb-0 fw-semibold">Vincular pago planeado</h1>
        <p class="review-month text-muted mb-0 review-exclusive" hidden>
            {{ $payment->period_month->locale('es')->isoFormat('MMMM [de] YYYY') }}
        </p>
    </div>
    <div class="col-md-6 text-md-end">
        <a href="{{ route('finance.planned.index', ['month' => $monthValue]) }}" class="btn btn-outline-primary">
            <i data-lucide="arrow-left" class="me-1" aria-hidden="true"></i>Regresar
        </a>
    </div>
</header>

<div class="card review-overview">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">{{ $payment->name }}</h2>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-3">
                <p class="text-muted mb-1">Vence</p>
                <strong>{{ $payment->due_date?->format('Y-m-d') ?? '-' }}</strong>
            </div>
            <div class="col-md-3 review-key">
                <p class="text-muted mb-1">Monto planeado</p>
                <strong>{{ $money($payment->amount) }}</strong>
            </div>
            <div class="col-md-3">
                <p class="text-muted mb-1">Categoría</p>
                <strong>{{ $payment->category?->name ?? '-' }}</strong>
            </div>
            <div class="col-md-3">
                <p class="text-muted mb-1">Estado</p>
                <span class="badge {{ $payment->status === 'paid' ? 'badge-soft-success' : 'badge-soft-warning' }}">
                    {{ $status }}
                </span>
            </div>
        </div>
    </div>
</div>

<div class="card review-candidates">
    <div class="card-header">
        <h2 id="flow-candidates" class="h4 card-title mb-0">{{ $hasLink ? 'Vínculo actual' : 'Movimientos del mes' }}</h2>
        @if ($payment->credit_installment_id)
            <p class="text-muted mt-1 mb-0">Desvincula primero la mensualidad desde Flujo planeado.</p>
        @elseif ($payment->credit_purchase_id)
            <p class="text-muted mt-1 mb-0">Este pago ya está vinculado a una compra a crédito.</p>
        @elseif ($payment->movement_id)
            <p class="text-muted mt-1 mb-0">Este pago ya tiene un gasto vinculado.</p>
            @if ($payment->movement?->user_id === $payment->user_id)
                <strong>{{ $payment->movement->description }} · {{ $money($payment->movement->amount) }}</strong>
            @endif
        @else
            <p class="review-exclusive text-muted mt-1 mb-0" hidden>
                Elige un gasto existente. Se marcará como pagado el monto planeado completo, aunque el importe del gasto sea distinto.
            </p>
        @endif
    </div>
    @unless ($hasLink)
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0" aria-labelledby="flow-candidates">
                <thead>
                    <tr>
                        <th scope="col">Fecha</th>
                        <th scope="col">Descripción</th>
                        <th scope="col">Cuenta</th>
                        <th scope="col">Categoría</th>
                        <th scope="col" class="text-end">Monto</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($movements as $movement)
                        @php
                            $sameAmount = abs((float) $movement->amount - (float) $payment->amount) <= 0.01;
                        @endphp
                        <tr data-flow-movement="{{ $movement->id }}">
                            <td class="review-date">{{ $movement->happened_on->format('Y-m-d') }}</td>
                            <td class="review-title">
                                {{ $movement->description }}
                                @if ($sameAmount)
                                    <span class="badge badge-soft-success ms-1">Monto coincide</span>
                                @endif
                            </td>
                            <td class="review-field"><span hidden>Cuenta</span>{{ $movement->account?->name ?? '-' }}</td>
                            <td class="review-field"><span hidden>Categoría</span>{{ $movement->category?->name ?? '-' }}</td>
                            <td class="text-end text-danger review-amount">{{ $money($movement->amount) }}</td>
                            <td class="text-end review-action">
                                <form method="POST" action="{{ route('finance.planned.link-movement', $payment) }}">
                                    @csrf
                                    <input type="hidden" name="movement_id" value="{{ $movement->id }}">
                                    <button type="submit" class="btn btn-sm btn-success" aria-label="Vincular {{ $movement->description }}">
                                        <i data-lucide="link" class="me-1" aria-hidden="true"></i>Vincular
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Sin movimientos de gasto para vincular</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endunless
</div>
</div>
@endsection
