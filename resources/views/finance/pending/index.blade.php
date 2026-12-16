@extends('layouts.vertical', ['title' => 'Pendientes por resolver'])

@section('content')
@include('finance.partials.flash')

<div class="finance-review finance-review-pending">
<div class="row align-items-center mb-3 review-heading">
    <div class="col-md-8">
        <h1 class="h4 mb-0 fw-semibold">Pendientes por resolver</h1>
        <div class="text-muted">Lo que está incompleto, vencido, sin ligar o con posible error. Esta pantalla solo detecta y te lleva a corregirlo a mano.</div>
    </div>
    <div class="col-md-4 text-md-end mt-3 mt-md-0">
        <a href="{{ route('finance.pending.index') }}" class="btn btn-outline-primary">
            <i data-lucide="refresh-cw" class="me-1"></i>Actualizar
        </a>
    </div>
</div>

@if ($summary['total'] === 0)
    <div class="card border-0 bg-success-subtle review-empty">
        <div class="card-body d-flex align-items-center gap-3">
            <i data-lucide="check-circle" class="text-success"></i>
            <div>
                <h2 class="h5 mb-0">Todo en orden</h2>
                <div class="text-muted">No se encontraron pendientes por resolver.</div>
            </div>
        </div>
    </div>
@else
    <nav class="card mb-3 review-index" id="review-index" aria-label="Grupos de pendientes" tabindex="-1">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center gap-2 review-links">
                <span class="badge badge-soft-danger fs-13 review-count">
                    <span class="review-classic">Total:</span><span class="d-none review-extra">Pendientes</span>
                    <span>{{ $summary['total'] }}</span>
                </span>
                @foreach ($groups as $group)
                    @if ($group['count'] > 0)
                        <a href="#group-{{ $group['key'] }}" class="badge badge-soft-warning fs-13 text-decoration-none">
                            <i data-lucide="{{ $group['icon'] }}" class="d-none review-extra"></i>
                            <span>{{ $group['title'] }}<span class="review-classic">:</span></span> <span>{{ $group['count'] }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    </nav>

    @foreach ($groups as $group)
        @if ($group['count'] > 0)
            <div class="card mb-3 review-group" id="group-{{ $group['key'] }}" tabindex="-1">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <h2 class="h5 card-title mb-0">
                        <i data-lucide="{{ $group['icon'] }}" class="me-1"></i>{{ $group['title'] }}
                    </h2>
                    <span class="badge badge-soft-secondary">{{ $group['count'] }}</span>
                    <a href="#review-index" class="btn btn-sm btn-outline-secondary d-none review-extra" aria-label="Volver a los grupos de pendientes">
                        <i data-lucide="arrow-up"></i>
                    </a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 review-table" aria-label="{{ $group['title'] }}">
                            <thead>
                                <tr>
                                    <th>Tipo</th>
                                    <th>Descripción</th>
                                    <th class="text-end">Monto</th>
                                    <th>Fecha</th>
                                    <th>Estado</th>
                                    <th class="text-end">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($group['items'] as $item)
                                    <tr class="review-case">
                                        <td class="text-nowrap" data-review-label="Tipo">{{ $item['tipo'] }}</td>
                                        <td data-review-label="Descripción">{{ $item['descripcion'] }}</td>
                                        <td class="text-end text-nowrap" data-review-label="Monto">
                                            @if (! is_null($item['monto']))
                                                ${{ number_format($item['monto'], 2) }}
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="text-nowrap" data-review-label="Fecha">
                                            {{ $item['fecha'] ? $item['fecha']->format('d/m/Y') : '—' }}
                                        </td>
                                        <td data-review-label="Estado"><span class="badge badge-soft-warning">{{ $item['estado'] }}</span></td>
                                        <td class="text-end text-nowrap" data-review-label="Acciones">
                                            @if ($group['key'] === 'san_juan_pending')
                                                <a href="{{ $item['url'] }}" class="btn btn-sm btn-outline-secondary" aria-label="Ir a San Juan · {{ $item['descripcion'] }}">
                                                    Ir a San Juan
                                                </a>
                                            @endif
                                            <a href="{{ $item['detail_url'] ?? $item['url'] }}" class="btn btn-sm btn-outline-primary" aria-label="{{ $item['accion'] }} · {{ $item['descripcion'] }}">
                                                {{ $item['accion'] }}
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
@endif
</div>
@endsection
