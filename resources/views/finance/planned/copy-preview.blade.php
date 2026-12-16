@extends('layouts.vertical', ['title' => 'Revisar plantilla de Flujo planeado'])

@section('content')
@php
    $backToMonth = route('finance.planned.index', ['month' => $sourceMonth->format('Y-m')]);
    $selected = array_map('strval', array_filter((array) old('selected', []), 'is_scalar'));
    $available = $payments->reject(fn ($payment) => $payment->already_in_target)->count();
@endphp

@include('finance.partials.flash')

<div class="finance-flow-review">
<header class="review-heading d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 fw-semibold mb-1">Revisar plantilla de Flujo planeado</h1>
        <p class="text-muted mb-0 review-classic-period">
            De {{ $sourceMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
            a {{ $targetMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
        </p>
    </div>
    <a href="{{ $backToMonth }}" class="btn btn-outline-secondary">
        <i data-lucide="arrow-left" class="me-1" aria-hidden="true"></i>Volver al flujo
    </a>
</header>

<div class="review-period" hidden>
    <div>
        <span>Mes de origen</span>
        <strong>{{ $sourceMonth->locale('es')->isoFormat('MMMM YYYY') }}</strong>
    </div>
    <i data-lucide="arrow-right" aria-hidden="true"></i>
    <div>
        <span>Mes de destino</span>
        <strong>{{ $targetMonth->locale('es')->isoFormat('MMMM YYYY') }}</strong>
    </div>
    <div class="review-availability">
        <span>Vista previa</span>
        <strong>{{ $available }} de {{ $payments->count() }} {{ $available === 1 ? 'disponible' : 'disponibles' }}</strong>
    </div>
</div>

<form method="POST" action="{{ route('finance.planned.copy') }}" class="card" data-copy-review novalidate>
    @csrf
    <input type="hidden" name="reviewed" value="1">
    <input type="hidden" name="source_month" value="{{ $sourceMonth->format('Y-m') }}">
    <input type="hidden" name="target_month" value="{{ $targetMonth->format('Y-m') }}">

    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h5 card-title mb-1">Pagos del mes origen</h2>
            <p class="text-muted mb-0">Marca los pagos vigentes y ajusta su importe o vencimiento para el nuevo mes.</p>
        </div>
        @if ($available)
            <div class="form-check mb-0" data-template-select-all hidden>
                <input class="form-check-input" type="checkbox" id="template-select-all">
                <label class="form-check-label" for="template-select-all">Seleccionar todos</label>
            </div>
        @endif
    </div>

    <ul class="list-group list-group-flush">
        @forelse ($payments as $payment)
            @php
                $alreadyInTarget = (bool) $payment->already_in_target;
                $status = match ($payment->status) {
                    'paid' => 'Pagado',
                    'overdue' => 'Vencido',
                    default => 'Pendiente',
                };
                $amount = old('drafts.'.$payment->id.'.amount', $payment->amount);
                $dueDate = old('drafts.'.$payment->id.'.due_date', $payment->template_due_date);
            @endphp
            <li class="list-group-item py-3" data-copy-row>
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-6">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="template-payment-{{ $payment->id }}"
                                name="selected[]" value="{{ $payment->id }}"
                                @checked(! $alreadyInTarget && in_array((string) $payment->id, $selected, true))
                                @disabled($alreadyInTarget)>
                            <label class="form-check-label fw-semibold" for="template-payment-{{ $payment->id }}">
                                {{ $payment->name }}
                            </label>
                            <small class="d-block text-muted">
                                {{ $status }}{{ $payment->account ? ' · '.$payment->account->name : '' }}
                                @if ($payment->is_automatic_charge)
                                    <span class="review-exclusive" hidden> · Cobro automático</span>
                                @endif
                            </small>
                            @if ($alreadyInTarget)
                                <small class="d-block text-info">Ya está en el mes destino</small>
                            @endif
                        </div>
                    </div>
                    <div class="col-5 col-md-3">
                        <label for="template-amount-{{ $payment->id }}" class="form-label small mb-1">
                            Importe<span class="visually-hidden"> de {{ $payment->name }}</span>
                        </label>
                        <input type="number" inputmode="decimal" step="0.01" min="0.01" class="form-control"
                            id="template-amount-{{ $payment->id }}" name="drafts[{{ $payment->id }}][amount]"
                            value="{{ is_scalar($amount) ? $amount : '' }}" @disabled($alreadyInTarget)
                            @if ($errors->has('drafts.'.$payment->id.'.amount')) aria-invalid="true" aria-describedby="amount-error-{{ $payment->id }}" @endif>
                        @error('drafts.'.$payment->id.'.amount')
                            <small id="amount-error-{{ $payment->id }}" class="invalid-feedback d-block">{{ $message }}</small>
                        @enderror
                    </div>
                    <div class="col-7 col-md-3">
                        <label for="template-due-date-{{ $payment->id }}" class="form-label small mb-1">
                            Vencimiento<span class="visually-hidden"> de {{ $payment->name }}</span>
                        </label>
                        <input type="date" class="form-control"
                            id="template-due-date-{{ $payment->id }}" name="drafts[{{ $payment->id }}][due_date]"
                            value="{{ is_scalar($dueDate) ? $dueDate : '' }}" @disabled($alreadyInTarget)
                            @if ($errors->has('drafts.'.$payment->id.'.due_date')) aria-invalid="true" aria-describedby="date-error-{{ $payment->id }}" @endif>
                        @error('drafts.'.$payment->id.'.due_date')
                            <small id="date-error-{{ $payment->id }}" class="invalid-feedback d-block">{{ $message }}</small>
                        @enderror
                    </div>
                </div>
            </li>
        @empty
            <li class="list-group-item text-muted py-3">Este mes no tiene pagos planeados disponibles para copiar.</li>
        @endforelse
    </ul>

    <div class="card-footer d-flex justify-content-end">
        <output class="review-selection" aria-live="polite" aria-atomic="true" data-copy-selection hidden></output>
        <a href="{{ $backToMonth }}" class="btn btn-outline-secondary review-exclusive" data-copy-cancel hidden>Cancelar</a>
        <button type="submit" class="btn btn-primary" data-copy-confirm @disabled(! $available)>
            <i data-lucide="copy" class="me-1" aria-hidden="true"></i>Copiar pagos seleccionados
        </button>
    </div>
</form>
</div>
@endsection

@section('scripts')
    <script src="{{ asset('js/finance-flow-review.js') }}?v={{ config('finance.version') }}" defer></script>
@endsection
