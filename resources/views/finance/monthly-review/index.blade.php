@extends('layouts.vertical', ['title' => 'Revisión mensual'])

@section('content')
@php
    $suggestions = collect($review['suggestions'] ?? []);
    $monthValue = $selectedMonth->format('Y-m');
@endphp

@include('finance.partials.flash')

<div class="finance-review finance-review-monthly">
<div class="row align-items-center mb-3 review-heading">
    <div class="col-md-7">
        <h1 class="h4 mb-0 fw-semibold">
            <span class="review-classic">Corrector mensual</span>
            <span class="d-none review-extra">Revisión mensual</span>
        </h1>
        <p class="text-muted mb-0">Revisión local de textos, categorías y personas. Nada se cambia sin que presiones Aplicar.</p>
    </div>
    <div class="col-md-5 mt-2 mt-md-0">
        <form method="GET" action="{{ route('finance.monthly-review.index') }}" class="d-flex justify-content-md-end gap-2">
            <input type="month" name="month" aria-label="Mes de revisión" class="form-control" style="max-width: 190px;" value="{{ $monthValue }}">
            <button type="submit" class="btn btn-outline-primary" data-ob-action="primary">
                <i data-lucide="search" class="me-1"></i>Revisar
            </button>
        </form>
    </div>
</div>

<div class="row g-3 mb-3 review-totals">
    <div class="col-xl-4 col-md-6">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Movimientos revisados</p>
                <h4 class="mb-0">{{ $review['movements_count'] ?? 0 }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Sugerencias encontradas</p>
                <h4 class="mb-0 text-warning">{{ $suggestions->count() }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-12">
        <div class="card mb-0 h-100">
            <div class="card-body">
                <p class="text-muted mb-1">Aplicables de forma segura</p>
                <h4 class="mb-0 text-success">{{ $review['applyable_count'] ?? 0 }}</h4>
            </div>
        </div>
    </div>
</div>

<div class="card review-group">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h4 card-title mb-0">Sugerencias</h2>
        @if (($ignoredCount ?? 0) > 0)
            <form method="POST" action="{{ route('finance.monthly-review.restore-ignored', ['month' => $monthValue]) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <i data-lucide="rotate-ccw" class="me-1"></i>Restaurar ignoradas ({{ $ignoredCount }})
                </button>
            </form>
        @endif
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 review-table" aria-label="Sugerencias del mes">
                <thead>
                    <tr>
                        <th>Tipo</th>
                        <th>Actual</th>
                        <th>Sugerencia</th>
                        <th>Motivo</th>
                        <th class="text-end">Afecta</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($suggestions as $suggestion)
                        @php($detailId = 'review-detail-' . $suggestion['key'])
                        @php($affected = collect($suggestion['movements'] ?? []))
                        <tr class="review-case">
                            <td data-review-label="Tipo">
                                <div class="fw-semibold">{{ $suggestion['title'] }}</div>
                                @if ($suggestion['applyable'])
                                    <span class="badge badge-soft-success">Aplicable</span>
                                @else
                                    <span class="badge badge-soft-warning">Manual</span>
                                @endif
                            </td>
                            <td data-review-label="Actual" style="min-width: 180px;">{{ $suggestion['current'] }}</td>
                            <td data-review-label="Sugerencia" style="min-width: 180px;">{{ $suggestion['suggestion'] }}</td>
                            <td data-review-label="Motivo" style="min-width: 260px;">{{ $suggestion['reason'] }}</td>
                            <td class="text-end" data-review-label="Afecta">
                                @if ($affected->isNotEmpty())
                                    <button type="button" class="btn btn-sm btn-link p-0 text-decoration-none review-toggle" data-bs-toggle="collapse" data-bs-target="#{{ $detailId }}" aria-expanded="false" aria-controls="{{ $detailId }}" aria-label="Ver movimientos de {{ $suggestion['current'] }} ({{ $suggestion['count'] }})">
                                        <span class="d-none review-extra">Detalle</span> {{ $suggestion['count'] }} <i data-lucide="chevron-down"></i>
                                    </button>
                                @else
                                    {{ $suggestion['count'] }}
                                @endif
                            </td>
                            <td class="text-end" data-review-label="Acciones">
                                <div class="d-inline-flex gap-2 review-actions">
                                    @if ($suggestion['applyable'])
                                        <form method="POST" action="{{ route('finance.monthly-review.apply', ['key' => $suggestion['key'], 'month' => $monthValue]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success review-apply" data-ob-action="primary">
                                                <i data-lucide="check" class="me-1"></i>Aplicar
                                            </button>
                                        </form>
                                    @elseif ($suggestion['type'] === 'similar_categories')
                                        <a href="{{ route('finance.categories.index') }}" class="btn btn-sm btn-primary d-none review-extra">Categorías</a>
                                    @endif
                                    <form method="POST" action="{{ route('finance.monthly-review.ignore', ['key' => $suggestion['key'], 'month' => $monthValue]) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                                            Ignorar
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        @if ($affected->isNotEmpty())
                            <tr class="review-detail">
                                <td colspan="6" class="p-0 border-0">
                                    <div class="collapse" id="{{ $detailId }}">
                                        <div class="p-3 bg-body-tertiary">
                                            <div class="small fw-semibold mb-2">Movimientos que afectaría ({{ $affected->count() }}):</div>
                                            <div class="table-responsive">
                                                <table class="table table-sm mb-0 align-middle" aria-label="Movimientos de {{ $suggestion['current'] }}">
                                                    <thead>
                                                        <tr>
                                                            <th>Fecha</th>
                                                            <th>Descripción</th>
                                                            <th class="text-end">Monto</th>
                                                            <th class="text-end"><span class="visually-hidden">Acción</span></th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        @foreach ($affected as $item)
                                                            <tr>
                                                                <td class="text-nowrap" data-review-label="Fecha">{{ $item['date'] }}</td>
                                                                <td data-review-label="Descripción">{{ $item['description'] }}</td>
                                                                <td class="text-end text-nowrap" data-review-label="Monto">${{ number_format($item['amount'], 2) }}</td>
                                                                <td class="text-end" data-review-label="Acciones">
                                                                    <a href="{{ route('finance.movements.edit', ['movement' => $item['id'], 'month' => $monthValue, 'return_to' => route('finance.monthly-review.index', ['month' => $monthValue], false)]) }}" class="btn btn-sm btn-link p-0 review-edit" title="Editar movimiento" aria-label="Editar movimiento {{ $item['description'] }} del {{ $item['date'] }}">
                                                                        <i data-lucide="pencil"></i> <span class="d-none review-extra">Editar</span>
                                                                    </a>
                                                                </td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                @if (($ignoredCount ?? 0) > 0)
                                    No quedan sugerencias visibles. Puedes restaurar las que ignoraste este mes.
                                @else
                                    No se encontraron textos o categorías para corregir en este mes.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="alert alert-info review-note">
    <strong>Regla de seguridad:</strong> las categorías parecidas solo se reportan. La unificación de historial se hace desde Categorías para evitar cambios masivos accidentales.
</div>
</div>
@endsection
