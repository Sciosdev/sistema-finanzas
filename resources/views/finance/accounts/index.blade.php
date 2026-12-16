@extends('layouts.vertical', ['title' => 'Cuentas'])

@section('css-after')
    @if (config('finance.orbita_enabled'))
        <link rel="stylesheet" href="{{ asset('css/finance-catalogs.css') }}?v={{ config('finance.version') }}">
    @endif
@endsection

@section('content')
@php
    // Un error al editar pertenece a su fila, incluso si el usuario cambia de ancho.
    $editing = filter_var(old('_catalog_id'), FILTER_VALIDATE_INT);
    $newValue = fn ($field, $default = null) => $editing ? $default : old($field, $default);
    $rowValue = fn ($row, $field) => $editing === $row->id ? old($field, $row->{$field}) : $row->{$field};
    $activeCount = $accounts->where('is_active', true)->count();
    $inactiveCount = $accounts->count() - $activeCount;
@endphp
<div class="finance-catalog catalog-accounts">
@include('finance.partials.flash')
@if ($editing && $errors->any())
    <button type="button" class="btn btn-outline-primary mb-3" data-catalog-retry="{{ $editing }}">Volver a la fila en edición</button>
@endif

<div class="row align-items-center mb-3 catalog-heading">
    <div class="col-md-8">
        <h1 class="h4 mb-0 fw-semibold">Cuentas financieras</h1>
        <p class="catalog-counts mb-0" hidden>
            <span>{{ $activeCount }} {{ $activeCount === 1 ? 'activa' : 'activas' }}</span>
            <span>{{ $inactiveCount }} {{ $inactiveCount === 1 ? 'inactiva' : 'inactivas' }}</span>
        </p>
        <p class="catalog-intro text-muted mb-0">Administra efectivo, bancos, tarjetas, créditos y billeteras sin perder historial.</p>
    </div>
    <div class="col-md-4 text-md-end mt-2 mt-md-0 catalog-shortcuts">
        <a hidden href="#catalog-overview" class="btn btn-outline-primary"><i data-lucide="wallet" aria-hidden="true"></i>Saldos</a>
        <a hidden href="#catalog-edit" class="btn btn-primary"><i data-lucide="pencil" aria-hidden="true"></i>Editar catálogo</a>
        <form method="POST" action="{{ route('finance.accounts.apply-colors') }}" class="d-inline"
              onsubmit="return confirm('Se asignarán colores distintos a tus cuentas (marcas conocidas y colores únicos para el resto). Podrás ajustar cualquiera. ¿Continuar?');">
            @csrf
            <button type="submit" class="btn btn-outline-primary">
                <i data-lucide="palette" class="me-1"></i>Aplicar colores sugeridos
            </button>
        </form>
    </div>
</div>

<div class="card catalog-new" id="catalog-create" tabindex="-1">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">Nueva cuenta</h2>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('finance.accounts.store') }}" class="needs-validation" novalidate>
            @csrf
            <div class="row g-3">
                <div class="col-xl-3 col-md-6">
                    <label class="form-label" for="new_accounts_name">Nombre</label>
                    <input id="new_accounts_name" type="text" name="name" class="form-control" value="{{ $newValue('name') }}" placeholder="Onix, Santander, Caja..." required>
                    <div class="invalid-feedback">Escribe el nombre de la cuenta.</div>
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="new_accounts_type">Tipo</label>
                    <select id="new_accounts_type" name="type" class="form-select" required>
                        @foreach ($typeOptions as $type => $label)
                            <option value="{{ $type }}" @selected($newValue('type', 'card') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="new_accounts_color">Color</label>
                    <input id="new_accounts_color" type="color" name="color" class="form-control form-control-color w-100" value="{{ $newValue('color', '#4d5761') }}">
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="new_accounts_display_order">Orden</label>
                    <input id="new_accounts_display_order" type="number" name="display_order" class="form-control" min="0" max="9999" value="{{ $newValue('display_order', 80) }}">
                </div>
                <div class="col-xl-3 col-md-4">
                    <span class="form-label d-block">Estado</span>
                    <input type="hidden" name="is_active" value="0">
                    <div class="form-check form-switch pt-2">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="new_account_active" @checked($newValue('is_active', '1'))>
                        <label class="form-check-label" for="new_account_active">Activa para capturas nuevas</label>
                    </div>
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="new_accounts_credit_limit">Límite de crédito</label>
                    <input id="new_accounts_credit_limit" type="number" name="credit_limit" class="form-control" step="0.01" min="0" value="{{ $newValue('credit_limit') }}" placeholder="Solo tarjetas">
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="new_accounts_statement_day">Día de corte</label>
                    <input id="new_accounts_statement_day" type="number" name="statement_day" class="form-control" min="1" max="31" value="{{ $newValue('statement_day') }}" placeholder="Ej. 31">
                </div>
                <div class="col-xl-2 col-md-4">
                    <label class="form-label" for="new_accounts_payment_day">Día de pago</label>
                    <input id="new_accounts_payment_day" type="number" name="payment_day" class="form-control" min="1" max="31" value="{{ $newValue('payment_day') }}" placeholder="Ej. 15">
                </div>
                <div class="col-12 catalog-help">
                    <small class="text-muted">En tarjetas de crédito, los días de corte y de pago sirven para calcular la fecha de pago de cada compra.</small>
                </div>
                <div class="col-xl-10 catalog-notes">
                    <label class="form-label" for="new_accounts_notes">Notas</label>
                    <input id="new_accounts_notes" type="text" name="notes" class="form-control" value="{{ $newValue('notes') }}" placeholder="Uso, banco, tarjeta, límite o aclaración interna">
                </div>
                <div class="col-xl-2 d-flex align-items-end justify-content-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i data-lucide="plus" class="me-1"></i>Agregar
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-3 catalog-types">
    @foreach ($accounts->groupBy('type') as $type => $rows)
        @php
            $typeActive = $rows->where('is_active', true)->count();
        @endphp
        <div class="col-xl-2 col-md-4 col-sm-6">
            <div class="border rounded p-3 h-100">
                <div class="text-muted small">{{ $typeOptions[$type] ?? ucfirst($type) }}</div>
                <div class="fs-4 fw-semibold">{{ $typeActive }}</div>
                <div class="text-muted small">{{ $typeActive === 1 ? 'activa' : 'activas' }} de {{ $rows->count() }}</div>
            </div>
        </div>
    @endforeach
</div>

@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
@endphp

<div class="card catalog-overview" id="catalog-overview" tabindex="-1">
    <div class="card-header">
        <h2 class="h4 card-title mb-1"><i data-lucide="wallet" class="me-1"></i>Saldo esperado por cuenta</h2>
        <p class="text-muted mb-0 small">
            Al saldo del último corte o al inicial se suman los ingresos y se restan los egresos posteriores. Compara el resultado con tu dinero disponible.
        </p>
    </div>
    <div class="card-body">
        <div class="row g-3">
            @forelse ($accounts->where('is_active', true) as $account)
                @php
                    $eb = $expectedBalances[$account->id] ?? ['expected' => 0, 'baseline' => 0, 'delta' => 0, 'since' => null, 'from_cut' => false];
                @endphp
                <div class="col-xl-3 col-md-4 col-sm-6">
                    <div class="border rounded p-3 h-100">
                        <div class="d-flex align-items-center gap-2 mb-1 catalog-account-name">
                            <span class="rounded-circle d-inline-block" style="width: 12px; height: 12px; background: {{ $account->color ?: '#4d5761' }}"></span>
                            <span class="fw-semibold text-truncate" title="{{ $account->name }}">{{ $account->name }}</span>
                            <span class="badge bg-secondary-subtle text-secondary ms-auto">{{ $typeOptions[$account->type] ?? ucfirst($account->type) }}</span>
                        </div>
                        <div class="fs-4 fw-bold {{ $eb['expected'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $money($eb['expected']) }}</div>
                        <div class="text-muted small">
                            @if ($eb['from_cut'])
                                Desde corte {{ $eb['since']->format('d/m/Y') }}
                            @else
                                Desde saldo inicial
                            @endif
                            · movimientos <span class="text-nowrap">{{ $eb['delta'] >= 0 ? '+' : '−' }}{{ $money(abs($eb['delta'])) }}</span>
                        </div>
                    </div>
                </div>
            @empty
                <div class="col-12">
                    <p class="text-muted mb-0">No hay cuentas activas para mostrar saldos.</p>
                </div>
            @endforelse
        </div>
        <div class="alert alert-secondary mt-3 mb-0 small">
            <i data-lucide="info" class="me-1"></i>
            Estos importes son los que se sugieren al registrar el <strong>Corte</strong> de hoy. Consultarlos mantiene intactos tus movimientos.
        </div>
    </div>
</div>

<div class="card catalog-editor" id="catalog-edit" tabindex="-1">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h2 class="h4 card-title mb-0">Catálogo de cuentas</h2>
            <p class="text-muted mb-0 small">Desactivar una cuenta la oculta de formularios nuevos, pero conserva movimientos, créditos, cortes e historial.</p>
        </div>
        <span class="badge bg-primary-subtle text-primary">{{ $activeCount }} {{ $activeCount === 1 ? 'activa' : 'activas' }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive d-none d-md-block">
            <table aria-label="Editar cuentas" class="table table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Cuenta</th>
                        <th>Tipo</th>
                        <th>Color</th>
                        <th>Orden</th>
                        <th>Límite</th>
                        <th>Corte</th>
                        <th>Pago</th>
                        <th>Estado</th>
                        <th>Notas</th>
                        <th class="text-end">Acción</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($accounts as $account)
                        @php
                            $formId = 'account_form_' . $account->id;
                        @endphp
                        <tr data-catalog-row="{{ $account->id }}">
                            <td class="catalog-name" style="min-width: 180px;">
                                <label class="catalog-label" for="{{ $formId }}_name" hidden>Cuenta</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_name" type="text" name="name" class="form-control form-control-sm" value="{{ $rowValue($account, 'name') }}" required>
                            </td>
                            <td class="catalog-type" style="min-width: 150px;">
                                <label class="catalog-label" for="{{ $formId }}_type" hidden>Tipo</label>
                                <select form="{{ $formId }}" id="{{ $formId }}_type" name="type" class="form-select form-select-sm" required>
                                    @foreach ($typeOptions as $type => $label)
                                        <option value="{{ $type }}" @selected($rowValue($account, 'type') === $type)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="catalog-color" style="min-width: 120px;">
                                <label class="catalog-label" for="{{ $formId }}_color" hidden>Color</label>
                                <div class="d-flex align-items-center gap-2">
                                    <input form="{{ $formId }}" id="{{ $formId }}_color" type="color" name="color" class="form-control form-control-color form-control-sm" value="{{ $rowValue($account, 'color') ?: '#4d5761' }}">
                                    <span data-catalog-color class="rounded-circle d-inline-block" style="width: 18px; height: 18px; background: {{ $account->color ?: '#4d5761' }}"></span>
                                </div>
                            </td>
                            <td class="catalog-display-order" style="width: 110px;">
                                <label class="catalog-label" for="{{ $formId }}_display_order" hidden>Orden</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_display_order" type="number" name="display_order" class="form-control form-control-sm" min="0" max="9999" value="{{ $rowValue($account, 'display_order') }}">
                            </td>
                            <td class="catalog-credit-limit" style="width: 120px;">
                                <label class="catalog-label" for="{{ $formId }}_credit_limit" hidden>Límite</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_credit_limit" type="number" name="credit_limit" class="form-control form-control-sm" step="0.01" min="0" value="{{ $rowValue($account, 'credit_limit') }}" placeholder="-">
                            </td>
                            <td class="catalog-statement-day" style="width: 90px;">
                                <label class="catalog-label" for="{{ $formId }}_statement_day" hidden>Corte</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_statement_day" type="number" name="statement_day" class="form-control form-control-sm" min="1" max="31" value="{{ $rowValue($account, 'statement_day') }}" placeholder="-">
                            </td>
                            <td class="catalog-payment-day" style="width: 90px;">
                                <label class="catalog-label" for="{{ $formId }}_payment_day" hidden>Pago</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_payment_day" type="number" name="payment_day" class="form-control form-control-sm" min="1" max="31" value="{{ $rowValue($account, 'payment_day') }}" placeholder="-">
                            </td>
                            <td class="catalog-status" style="min-width: 150px;">
                                <span class="catalog-label" hidden>Estado</span>
                                <input form="{{ $formId }}" type="hidden" name="is_active" value="0">
                                <div class="form-check form-switch">
                                    <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_active" value="1" id="account_active_{{ $account->id }}" @checked($rowValue($account, 'is_active'))>
                                    <label class="form-check-label" for="account_active_{{ $account->id }}">
                                        {{ $rowValue($account, 'is_active') ? 'Activa' : 'Inactiva' }}
                                    </label>
                                </div>
                            </td>
                            <td class="catalog-notes" style="min-width: 260px;">
                                <label class="catalog-label" for="{{ $formId }}_notes" hidden>Notas</label>
                                <input form="{{ $formId }}" id="{{ $formId }}_notes" type="text" name="notes" class="form-control form-control-sm" value="{{ $rowValue($account, 'notes') }}">
                            </td>
                            <td class="catalog-actions text-end">
                                <form id="{{ $formId }}" method="POST" action="{{ route('finance.accounts.update', $account) }}" class="d-inline">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="_catalog_id" value="{{ $account->id }}">
                                    <button type="submit" aria-label="Guardar cuenta {{ $account->name }}" class="btn btn-sm btn-outline-primary">
                                        <i data-lucide="save" class="me-1"></i>Guardar
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Vista móvil: una tarjeta editable por cuenta (form propio por tarjeta). --}}
        <div class="d-md-none finance-mobile-list">
            @foreach ($accounts as $account)
                @php
                    $formId = 'account_form_m_' . $account->id;
                @endphp
                <div class="finance-mobile-row px-3 py-3 border-bottom" data-catalog-row="{{ $account->id }}">
                    <form id="{{ $formId }}" method="POST" action="{{ route('finance.accounts.update', $account) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="_catalog_id" value="{{ $account->id }}">
                    </form>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span data-catalog-color class="rounded-circle d-inline-block flex-shrink-0" style="width: 14px; height: 14px; background: {{ $account->color ?: '#4d5761' }}"></span>
                        <input form="{{ $formId }}" aria-label="Nombre de la cuenta" type="text" name="name" class="form-control form-control-sm fw-semibold" value="{{ $rowValue($account, 'name') }}" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1" for="{{ $formId }}_type">Tipo</label>
                            <select form="{{ $formId }}" id="{{ $formId }}_type" name="type" class="form-select form-select-sm" required>
                                @foreach ($typeOptions as $type => $label)
                                    <option value="{{ $type }}" @selected($rowValue($account, 'type') === $type)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <span class="form-label d-block small mb-1">Estado</span>
                            <input form="{{ $formId }}" type="hidden" name="is_active" value="0">
                            <div class="form-check form-switch pt-1">
                                <input form="{{ $formId }}" class="form-check-input" type="checkbox" name="is_active" value="1" id="account_active_m_{{ $account->id }}" @checked($rowValue($account, 'is_active'))>
                                <label class="form-check-label small" for="account_active_m_{{ $account->id }}">{{ $rowValue($account, 'is_active') ? 'Activa' : 'Inactiva' }}</label>
                            </div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1" for="{{ $formId }}_color">Color</label>
                            <input form="{{ $formId }}" id="{{ $formId }}_color" type="color" name="color" class="form-control form-control-color form-control-sm w-100" value="{{ $rowValue($account, 'color') ?: '#4d5761' }}">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1" for="{{ $formId }}_display_order">Orden</label>
                            <input form="{{ $formId }}" id="{{ $formId }}_display_order" type="number" name="display_order" class="form-control form-control-sm" min="0" max="9999" value="{{ $rowValue($account, 'display_order') }}">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="{{ $formId }}_credit_limit">Límite</label>
                            <input form="{{ $formId }}" id="{{ $formId }}_credit_limit" type="number" name="credit_limit" class="form-control form-control-sm" step="0.01" min="0" value="{{ $rowValue($account, 'credit_limit') }}" placeholder="-">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="{{ $formId }}_statement_day">Corte</label>
                            <input form="{{ $formId }}" id="{{ $formId }}_statement_day" type="number" name="statement_day" class="form-control form-control-sm" min="1" max="31" value="{{ $rowValue($account, 'statement_day') }}" placeholder="-">
                        </div>
                        <div class="col-4">
                            <label class="form-label small mb-1" for="{{ $formId }}_payment_day">Pago</label>
                            <input form="{{ $formId }}" id="{{ $formId }}_payment_day" type="number" name="payment_day" class="form-control form-control-sm" min="1" max="31" value="{{ $rowValue($account, 'payment_day') }}" placeholder="-">
                        </div>
                        <div class="col-12">
                            <label class="form-label small mb-1" for="{{ $formId }}_notes">Notas</label>
                            <input form="{{ $formId }}" id="{{ $formId }}_notes" type="text" name="notes" class="form-control form-control-sm" value="{{ $rowValue($account, 'notes') }}">
                        </div>
                    </div>
                    <div class="d-grid mt-2">
                        <button form="{{ $formId }}" aria-label="Guardar cuenta {{ $account->name }}" type="submit" class="btn btn-sm btn-outline-primary">
                            <i data-lucide="save" class="me-1"></i>Guardar
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
</div>
@endsection

@section('scripts')
    @include('finance.partials.catalog-interactions')
@endsection
