@extends('layouts.vertical', ['title' => 'Revisar plantilla de Flujo planeado'])

@section('content')
@php
    $selected = array_map('strval', array_filter((array) old('selected', []), 'is_scalar'));
    $hasAvailablePayments = $payments->contains(fn ($payment) => ! $payment->already_in_target);
@endphp

@include('finance.partials.flash')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h4 class="fw-semibold mb-1">Revisar plantilla de Flujo planeado</h4>
        <p class="text-muted mb-0">
            De {{ $sourceMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
            a {{ $targetMonth->locale('es')->isoFormat('MMMM [de] YYYY') }}
        </p>
    </div>
    <a href="{{ route('finance.planned.index', ['month' => $sourceMonth->format('Y-m')]) }}" class="btn btn-outline-secondary">
        <i data-lucide="arrow-left" class="me-1"></i>Volver al flujo
    </a>
</div>

<form method="POST" action="{{ route('finance.planned.copy') }}" class="card" novalidate>
    @csrf
    <input type="hidden" name="reviewed" value="1">
    <input type="hidden" name="source_month" value="{{ $sourceMonth->format('Y-m') }}">
    <input type="hidden" name="target_month" value="{{ $targetMonth->format('Y-m') }}">

    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="card-title mb-1">Pagos del mes origen</h5>
            <p class="text-muted mb-0">Marca los pagos vigentes y ajusta su importe o vencimiento para el nuevo mes.</p>
        </div>
        @if ($hasAvailablePayments)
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
                    'skipped' => 'No pagado',
                    'overdue' => 'Vencido',
                    default => 'Pendiente',
                };
                $amount = old('drafts.'.$payment->id.'.amount', $payment->amount);
                $dueDate = old('drafts.'.$payment->id.'.due_date', $payment->template_due_date);
            @endphp
            <li class="list-group-item py-3">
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
                        <input type="number" step="0.01" min="0.01" class="form-control"
                            id="template-amount-{{ $payment->id }}" name="drafts[{{ $payment->id }}][amount]"
                            value="{{ is_scalar($amount) ? $amount : '' }}" @disabled($alreadyInTarget)>
                    </div>
                    <div class="col-7 col-md-3">
                        <label for="template-due-date-{{ $payment->id }}" class="form-label small mb-1">
                            Vencimiento<span class="visually-hidden"> de {{ $payment->name }}</span>
                        </label>
                        <input type="date" class="form-control"
                            id="template-due-date-{{ $payment->id }}" name="drafts[{{ $payment->id }}][due_date]"
                            value="{{ is_scalar($dueDate) ? $dueDate : '' }}" @disabled($alreadyInTarget)>
                    </div>
                </div>
            </li>
        @empty
            <li class="list-group-item text-muted py-3">Este mes no tiene pagos planeados disponibles para copiar.</li>
        @endforelse
    </ul>

    <div class="card-footer d-flex justify-content-end">
        <button type="submit" class="btn btn-primary" @disabled(! $hasAvailablePayments)>
            <i data-lucide="copy" class="me-1"></i>Copiar pagos seleccionados
        </button>
    </div>
</form>
@endsection

@section('scripts')
<script>
    const templateSelectAll = document.querySelector('#template-select-all');

    if (templateSelectAll) {
        const templatePayments = document.querySelectorAll('[name="selected[]"]:enabled');

        const updateTemplateSelection = () => {
            const count = document.querySelectorAll('[name="selected[]"]:enabled:checked').length;
            templateSelectAll.checked = count === templatePayments.length;
            templateSelectAll.indeterminate = count > 0 && count < templatePayments.length;
        };

        templateSelectAll.closest('[data-template-select-all]').hidden = false;
        templateSelectAll.addEventListener('change', () => {
            templatePayments.forEach(payment => payment.checked = templateSelectAll.checked);
            updateTemplateSelection();
        });
        templatePayments.forEach(payment => payment.addEventListener('change', updateTemplateSelection));
        updateTemplateSelection();
    }
</script>
@endsection
