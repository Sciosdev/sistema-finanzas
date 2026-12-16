@extends('layouts.vertical', ['title' => 'Importar histórico'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $preview = $preview ?? null;
    $types = ['income' => 'Ingreso', 'expense' => 'Egreso', 'yield' => 'Rendimiento', 'transfer' => 'Transferencia', 'adjustment' => 'Ajuste'];
@endphp

@include('finance.partials.flash')

<section class="finance-imports" aria-labelledby="import-title">
    <header class="import-heading mb-3">
        <h1 class="h4 mb-0 fw-semibold" id="import-title">
            <span class="import-classic">Importar reporte histórico 2025/2026</span>
            <span class="import-orbita" hidden>Importar histórico</span>
        </h1>
        <p class="text-muted mb-0">{{ $preview ? 'Revisa las filas antes de confirmar. Aún no se ha guardado ningún movimiento.' : 'Primero se valida el CSV. Después decides si guardas los movimientos válidos.' }}</p>
    </header>

    <section class="card import-upload" aria-labelledby="import-file-title">
        <div class="card-header">
            <h2 class="h4 card-title mb-0" id="import-file-title">Archivo CSV</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('finance.imports.historical.preview') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
                @csrf
                <div class="col-lg-6">
                    <label for="historical-csv" class="form-label">CSV del reporteador</label>
                    <input type="file" id="historical-csv" name="file" class="form-control" accept=".csv,text/csv" required
                           aria-describedby="import-file-help" @error('file') aria-invalid="true" @enderror>
                    <div class="form-text" id="import-file-help">Máximo 10 MB. Si usas Excel, guarda una copia como CSV.</div>
                </div>
                <div class="col-lg-3 d-grid">
                    <button type="submit" class="btn btn-outline-primary" data-ob-action="primary" data-import-preview>
                        <i data-lucide="file-search" class="me-1" aria-hidden="true"></i>Validar vista previa
                    </button>
                </div>
                <div class="col-lg-3 d-grid">
                    <a href="{{ route('finance.imports.historical.template') }}" class="btn btn-outline-success" data-ob-action="secondary" data-import-template>
                        <i data-lucide="download" class="me-1" aria-hidden="true"></i>Descargar plantilla
                    </a>
                </div>
            </form>

            <aside class="alert alert-info mt-3 mb-0 import-guide" aria-label="Formato del CSV">
                <strong>Columnas obligatorias</strong>
                <div class="import-columns">
                    <span>fecha</span>, <span>tipo</span>, <span>descripcion</span>, <span>monto</span>
                </div>
                <p class="import-orbita" hidden>Usa fechas como 2026-12-01 e importes positivos. Indica el tipo con ingreso, egreso, rendimiento, transferencia o ajuste.</p>
                <details>
                    <summary>Columnas opcionales y nombres alternativos</summary>
                    <p>También puedes incluir cuenta, categoria, persona, notas, san_juan, renta, desconocido y diferencia_conciliacion.</p>
                    <p>Se aceptan nombres como date, concepto, importe, cantidad, categoría, tarjeta, diferencia y resta_corte.</p>
                    <p class="mb-0">Comprueba que la diferencia de conciliación sea cero. Puedes separar las columnas con comas o punto y coma.</p>
                </details>
            </aside>
        </div>
    </section>

    @if ($preview)
        @php
            $rows = $preview['rows'] ?? [];
            $valid = $preview['valid_count'] ?? 0;
            $duplicates = collect($rows)->filter(fn ($row) => $row['valid'] && $row['duplicate'])->count();
            $summary = [
                ['Movimientos válidos', $valid, 'success'],
                ['Advertencias', $preview['warning_count'] ?? 0, 'warning'],
                ['Filas con errores', $preview['error_count'] ?? 0, 'danger'],
                ['Duplicados', $duplicates, 'muted'],
            ];
        @endphp
        <section data-import-review aria-labelledby="import-review-title">
            <div class="row g-3 mb-3 import-overview">
                @foreach ($summary as [$label, $count, $color])
                    <div class="col-xl-3 col-6">
                        <div class="card h-100 mb-0">
                            <div class="card-body">
                                <p class="text-muted mb-1">{{ $label }}</p>
                                <strong class="h4 mb-0 text-{{ $color }}">{{ $count }}</strong>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="card">
                <div class="card-header import-toolbar">
                    <div>
                        <h2 class="h4 card-title mb-0" id="import-review-title">Vista previa</h2>
                        <p class="text-muted mb-0" role="status" data-import-count>{{ count($rows) }} {{ count($rows) === 1 ? 'fila' : 'filas' }}</p>
                    </div>
                    @if ($rows)
                        <div data-import-filters hidden>
                            <label class="form-label mb-0" for="import-filter">Mostrar</label>
                            <select id="import-filter" class="form-select" data-import-filter aria-controls="import-rows">
                                <option value="all">Todas las filas</option>
                                <option value="ready">Válidas</option>
                                <option value="warning">Con advertencias</option>
                                <option value="error">Con errores</option>
                                <option value="duplicate">Duplicados</option>
                            </select>
                        </div>
                    @endif
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 560px;" tabindex="0" role="region" aria-label="Detalle de las filas del CSV">
                        <table class="table table-hover mb-0" aria-labelledby="import-review-title">
                            <thead>
                                <tr>
                                    <th scope="col">Línea</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col">Fecha</th>
                                    <th scope="col">Tipo</th>
                                    <th scope="col">Descripción</th>
                                    <th scope="col">Cuenta</th>
                                    <th scope="col">Categoría</th>
                                    <th scope="col">Persona</th>
                                    <th scope="col" class="text-end">Monto</th>
                                    <th scope="col">Observaciones</th>
                                </tr>
                            </thead>
                            <tbody id="import-rows">
                                @forelse ($rows as $row)
                                    @php($state = ! $row['valid'] ? 'error' : ($row['duplicate'] ? 'duplicate' : 'ready'))
                                    <tr data-import-line="{{ $row['line'] }}" data-import-state="{{ $state }}" @if (! empty($row['warnings'])) data-import-warning @endif>
                                        <th scope="row" class="import-line"><span class="import-orbita" hidden>Línea </span>{{ $row['line'] }}</th>
                                        <td class="import-state">
                                            @if ($state === 'error')
                                                <span class="badge badge-soft-danger">Error</span>
                                            @elseif ($state === 'duplicate')
                                                <span class="badge badge-soft-warning">Duplicado</span>
                                            @else
                                                <span class="badge badge-soft-success">Listo</span>
                                            @endif
                                        </td>
                                        <td class="import-date">{{ $row['happened_on'] ?? '—' }}</td>
                                        <td class="import-type">{{ $types[$row['movement_type']] ?? '—' }}</td>
                                        <td class="import-description">{{ $row['description'] ?: '—' }}</td>
                                        <td class="import-account" data-label="Cuenta">{{ $row['account_name'] ?: '—' }}</td>
                                        <td class="import-category" data-label="Categoría">{{ $row['category_name'] ?: '—' }}</td>
                                        <td class="import-person" data-label="Persona">{{ $row['person_name'] ?: '—' }}</td>
                                        <td class="import-amount text-end">{{ $money($row['amount'] ?? 0) }}</td>
                                        <td class="import-notes" style="min-width: 280px;">
                                            @foreach ($row['errors'] ?? [] as $error)
                                                <div class="text-danger small">{{ $error }}</div>
                                            @endforeach
                                            @foreach ($row['warnings'] ?? [] as $warning)
                                                <div class="text-warning small"><strong>Advertencia. </strong>{{ $warning }}</div>
                                            @endforeach
                                            @if (empty($row['errors']) && empty($row['warnings']))
                                                <span class="text-muted small">Sin observaciones</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="text-center text-muted py-4">El archivo no contiene movimientos.</td>
                                    </tr>
                                @endforelse
                                @if ($rows)
                                    <tr data-import-empty hidden>
                                        <td colspan="10" class="text-center text-muted py-4">No hay filas que coincidan con este filtro.</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer import-actions">
                    <p class="mb-3" id="import-decision">
                        @if ($valid > 0)
                            <strong>{{ $valid === 1 ? 'Se guardará 1 movimiento válido.' : "Se guardarán los {$valid} movimientos válidos." }}</strong>
                            <span class="text-muted">Las filas válidas con advertencias se incluyen. Los filtros solo cambian la vista.</span>
                        @else
                            <strong>No hay movimientos válidos para guardar.</strong>
                            <span class="text-muted">Cancela la vista previa para revisar otro archivo.</span>
                        @endif
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('finance.imports.historical.cancel') }}">
                            @csrf
                            <input type="hidden" name="preview_id" value="{{ $preview['preview_id'] }}">
                            <button type="submit" class="btn btn-outline-secondary" data-import-cancel>Cancelar sin guardar</button>
                        </form>
                        <form method="POST" action="{{ route('finance.imports.historical.store') }}">
                            @csrf
                            <input type="hidden" name="preview_id" value="{{ $preview['preview_id'] }}">
                            <button type="submit" class="btn btn-success" data-ob-action="primary" data-import-confirm aria-describedby="import-decision" @disabled($valid <= 0)>
                                <i data-lucide="save" class="me-1" aria-hidden="true"></i>Guardar movimientos válidos
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    @endif
</section>
@endsection
