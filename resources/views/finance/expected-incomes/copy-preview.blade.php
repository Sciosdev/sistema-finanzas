@extends('layouts.vertical', ['title' => 'Revisar plantilla de ingresos'])

@section('content')
@php
    $selected = array_map('strval', array_filter((array) old('selected', []), 'is_scalar'));
    $hasAvailableIncomes = $incomes->contains(fn ($income) => ! $income->already_in_target);
@endphp

@include('finance.partials.flash')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-semibold mb-1">Revisar plantilla de ingresos</h4>
        <p class="text-muted mb-0">
            De {{ $sourceMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
            a {{ $targetMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
        </p>
    </div>
    <a href="{{ route('finance.expected-incomes.index', ['month' => $sourceMonth->format('Y-m')]) }}" class="btn btn-outline-secondary">
        <i data-lucide="arrow-left" class="me-1"></i>Volver a ingresos
    </a>
</div>

<form method="POST" action="{{ route('finance.expected-incomes.copy') }}" class="card" novalidate>
    @csrf
    <input type="hidden" name="reviewed" value="1">
    <input type="hidden" name="source_month" value="{{ $sourceMonth->format('Y-m') }}">
    <input type="hidden" name="target_month" value="{{ $targetMonth->format('Y-m') }}">

    <div class="card-header">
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
            <li class="list-group-item py-3">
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
                        <input type="number" step="0.01" min="0.01" class="form-control"
                            id="income-amount-{{ $income->id }}" name="drafts[{{ $income->id }}][amount]"
                            value="{{ is_scalar($amount) ? $amount : '' }}" @disabled($income->already_in_target)>
                    </div>
                    <div class="col-7 col-md-3">
                        <label for="income-date-{{ $income->id }}" class="form-label small mb-1">
                            Fecha esperada<span class="visually-hidden"> de {{ $income->name }}</span>
                        </label>
                        <input type="date" class="form-control"
                            id="income-date-{{ $income->id }}" name="drafts[{{ $income->id }}][due_date]"
                            value="{{ is_scalar($dueDate) ? $dueDate : '' }}" @disabled($income->already_in_target)>
                    </div>
                </div>
            </li>
        @empty
            <li class="list-group-item text-muted py-3">Este mes no tiene ingresos para copiar. Las rentas de contratos vigentes aparecen automáticamente.</li>
        @endforelse
    </ul>
    <div class="card-footer d-flex justify-content-end">
        <button type="submit" class="btn btn-primary" @disabled(! $hasAvailableIncomes)>
            <i data-lucide="copy" class="me-1"></i>Copiar ingresos seleccionados
        </button>
    </div>
</form>
@endsection
