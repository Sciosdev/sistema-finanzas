@extends('layouts.vertical', ['title' => 'Revisar plantilla de ingresos'])

@section('content')
@php
    $backToMonth = route('finance.expected-incomes.index', ['month' => $sourceMonth->format('Y-m')]);
    $selected = array_map('strval', array_filter((array) old('selected', []), 'is_scalar'));
    $available = $incomes->reject(fn ($income) => $income->already_in_target)->count();
@endphp

@include('finance.partials.flash')

<div class="finance-flow-review">
<header class="review-heading d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 fw-semibold mb-1">Revisar plantilla de ingresos</h1>
        <p class="text-muted mb-0 review-classic-period">
            De {{ $sourceMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
            a {{ $targetMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
        </p>
    </div>
    <a href="{{ $backToMonth }}" class="btn btn-outline-secondary">
        <i data-lucide="arrow-left" class="me-1" aria-hidden="true"></i>Volver a ingresos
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
        <strong>{{ $available }} de {{ $incomes->count() }} {{ $available === 1 ? 'disponible' : 'disponibles' }}</strong>
    </div>
</div>

<form method="POST" action="{{ route('finance.expected-incomes.copy') }}" class="card" data-copy-review novalidate>
    @csrf
    <input type="hidden" name="reviewed" value="1">
    <input type="hidden" name="source_month" value="{{ $sourceMonth->format('Y-m') }}">
    <input type="hidden" name="target_month" value="{{ $targetMonth->format('Y-m') }}">

    <div class="card-header">
        <h2 class="h5 card-title mb-1 review-exclusive" hidden>Ingresos del mes origen</h2>
        <p class="mb-0">Marca los ingresos que volverás a recibir y ajusta el importe o la fecha esperada de cada uno.</p>
    </div>
    <ul class="list-group list-group-flush">
        @forelse ($incomes as $income)
            @php
                $amount = old('drafts.'.$income->id.'.amount', $income->amount);
                $dueDate = old('drafts.'.$income->id.'.due_date', $income->template_due_date);
                $sourceDetails = array_filter([
                    $income->person?->name !== $income->name ? $income->person?->name : null,
                    $income->due_date?->format('d/m/Y'),
                    '$'.number_format((float) $income->amount, 2),
                    match ($income->status) {
                        'received' => 'Recibido',
                        'partial' => 'Recibido en parte',
                        'skipped' => 'No recibido',
                        'overdue' => 'Vencido',
                        default => 'Pendiente',
                    },
                ]);
            @endphp
            <li class="list-group-item py-3" data-copy-row>
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-6">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="income-select-{{ $income->id }}"
                                name="selected[]" value="{{ $income->id }}"
                                @checked(! $income->already_in_target && in_array((string) $income->id, $selected, true))
                                @disabled($income->already_in_target)>
                            <label class="form-check-label fw-semibold" for="income-select-{{ $income->id }}">
                                {{ $income->name }}
                                <small class="d-block text-muted fw-normal">{{ implode(' · ', $sourceDetails) }}</small>
                            </label>
                            @if ($income->exclude_from_forecast)
                                <small class="d-block text-warning">Deuda por cobrar · Fuera de la previsión</small>
                            @endif
                            @if ($income->already_in_target)
                                <small class="d-block text-info">Ya está en el mes destino</small>
                            @endif
                        </div>
                    </div>
                    <div class="col-5 col-md-3">
                        <label for="income-amount-{{ $income->id }}" class="form-label small mb-1">
                            Importe<span class="visually-hidden"> de {{ $income->name }}</span>
                        </label>
                        <input type="number" inputmode="decimal" step="0.01" min="0.01" class="form-control"
                            id="income-amount-{{ $income->id }}" name="drafts[{{ $income->id }}][amount]"
                            value="{{ is_scalar($amount) ? $amount : '' }}" @disabled($income->already_in_target)
                            @if ($errors->has('drafts.'.$income->id.'.amount')) aria-invalid="true" aria-describedby="amount-error-{{ $income->id }}" @endif>
                        @error('drafts.'.$income->id.'.amount')
                            <small id="amount-error-{{ $income->id }}" class="invalid-feedback d-block">{{ $message }}</small>
                        @enderror
                    </div>
                    <div class="col-7 col-md-3">
                        <label for="income-date-{{ $income->id }}" class="form-label small mb-1">
                            Fecha esperada<span class="visually-hidden"> de {{ $income->name }}</span>
                        </label>
                        <input type="date" class="form-control"
                            id="income-date-{{ $income->id }}" name="drafts[{{ $income->id }}][due_date]"
                            value="{{ is_scalar($dueDate) ? $dueDate : '' }}" @disabled($income->already_in_target)
                            @if ($errors->has('drafts.'.$income->id.'.due_date')) aria-invalid="true" aria-describedby="date-error-{{ $income->id }}" @endif>
                        @error('drafts.'.$income->id.'.due_date')
                            <small id="date-error-{{ $income->id }}" class="invalid-feedback d-block">{{ $message }}</small>
                        @enderror
                    </div>
                </div>
            </li>
        @empty
            <li class="list-group-item text-muted py-3">Este mes no tiene ingresos para copiar. Las rentas de contratos vigentes aparecen automáticamente.</li>
        @endforelse
    </ul>
    <div class="card-footer d-flex justify-content-end">
        <output class="review-selection" aria-live="polite" aria-atomic="true" data-copy-selection hidden></output>
        <a href="{{ $backToMonth }}" class="btn btn-outline-secondary review-exclusive" data-copy-cancel hidden>Cancelar</a>
        <button type="submit" class="btn btn-primary" data-copy-confirm @disabled(! $available)>
            <i data-lucide="copy" class="me-1" aria-hidden="true"></i>Copiar ingresos seleccionados
        </button>
    </div>
</form>
</div>
@endsection

@section('scripts')
    <script src="{{ asset('js/finance-flow-review.js') }}?v={{ config('finance.version') }}" defer></script>
@endsection
