@extends('layouts.vertical', ['title' => 'Diagnóstico de finanzas'])

@section('content')
@php
    $statusMeta = [
        'ok' => ['label' => 'Correcto', 'title' => 'Correctas', 'color' => 'success', 'icon' => 'check-circle'],
        'warning' => ['label' => 'Aviso', 'title' => 'Avisos', 'color' => 'warning', 'icon' => 'alert-triangle'],
        'fail' => ['label' => 'Error', 'title' => 'Errores', 'color' => 'danger', 'icon' => 'x-circle'],
        'total' => ['title' => 'Total', 'color' => 'primary'],
    ];
@endphp

<section class="finance-admin finance-health" aria-labelledby="health-title">
    <div class="row align-items-center mb-3 operations-heading">
        <header class="col-md-8 admin-heading">
            <h1 id="health-title" class="h4 mb-0 fw-semibold">Diagnóstico de finanzas</h1>
            <span class="admin-role" hidden>Solo propietario</span>
            <p class="text-muted mb-0">Consulta la configuración, las dependencias y los permisos del sistema.</p>
        </header>
        <div class="col-md-4 text-md-end mt-3 mt-md-0">
            <a href="{{ route('finance.health.index') }}" class="btn btn-outline-primary" data-ob-action="primary">
                <i data-lucide="refresh-cw" class="me-1" aria-hidden="true"></i>Actualizar diagnóstico
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3 health-summary" role="group" aria-label="Comprobaciones por estado">
        @foreach ($statusMeta as $key => $meta)
            <div @class(['col-md-3 col-6', 'health-total' => $key === 'total'])>
                <div @class(['card mb-0 h-100 border-0', 'bg-'.$meta['color'].'-subtle', 'admin-hero' => $key === 'total'])>
                    <div class="card-body">
                        <p class="text-muted mb-1">{{ $meta['title'] }}</p>
                        <div class="h3 mb-0 health-count">{{ $summary[$key] }}</div>
                        <button type="button" class="health-filter" data-health-filter="{{ $key === 'total' ? 'all' : $key }}"
                                aria-controls="health-checks" aria-pressed="{{ $key === 'total' ? 'true' : 'false' }}"
                                aria-label="{{ $key === 'total' ? 'Ver todas las comprobaciones' : 'Filtrar por '.$meta['title'] }} ({{ $summary[$key] }})" hidden>
                            <i data-lucide="filter" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="alert alert-info health-note">
        Las rutas y dependencias se revisan sin hacer solicitudes HTTP internas.
        Si esta pantalla presenta un error 500, el diagnóstico alternativo en <code>/_health/triage?key=TOKEN</code> requiere <code>FINANCE_HEALTH_TOKEN</code>.
    </div>

    <div class="card health-results">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 id="health-results-title" class="h4 card-title mb-0">Comprobaciones</h2>
            <span id="health-filter-status" role="status" class="text-muted" hidden></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table id="health-checks" class="table table-hover mb-0 align-middle health-checks" aria-labelledby="health-results-title">
                    <thead>
                        <tr>
                            <th scope="col">Estado</th>
                            <th scope="col">Comprobación</th>
                            <th scope="col">Mensaje</th>
                            <th scope="col">Detalle técnico</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($checks as $check)
                            @php($meta = $statusMeta[$check['status']] ?? $statusMeta['warning'])
                            <tr data-health-status="{{ $check['status'] }}">
                                <td>
                                    <span class="badge badge-soft-{{ $meta['color'] }}">
                                        <i data-lucide="{{ $meta['icon'] }}" class="me-1" aria-hidden="true"></i>{{ $meta['label'] }}
                                    </span>
                                </td>
                                <th scope="row" class="fw-semibold">{{ $check['name'] }}</th>
                                <td>{{ $check['message'] }}</td>
                                <td><code>{{ $check['detail'] }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
@endsection

@section('scripts')
<script>
    (() => {
        const section = document.querySelector('.finance-health');
        const buttons = section.querySelectorAll('[data-health-filter]');
        const rows = section.querySelectorAll('[data-health-status]');
        const result = document.getElementById('health-filter-status');

        function select(button) {
            const filter = button.dataset.healthFilter;
            let visible = 0;
            buttons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
            rows.forEach(row => {
                const show = filter === 'all' || row.dataset.healthStatus === filter;
                row.classList.toggle('health-filtered-out', !show);
                if (show) visible++;
            });
            result.textContent = visible + ' de ' + rows.length;
        }

        buttons.forEach(button => button.addEventListener('click', () => select(button)));
        select(section.querySelector('[data-health-filter="all"]'));
        section.classList.add('health-interactive');
    })();
</script>
@endsection
