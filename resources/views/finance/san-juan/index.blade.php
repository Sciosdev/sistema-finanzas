@extends('layouts.vertical', ['title' => 'San Juan'])

@section('content')
@php
    // Los formularios de alta y edición comparten nombres de campos, no borradores.
    $retry = filter_var(old('_rental_contract_id'), FILTER_VALIDATE_INT);
    $newValue = fn ($key) => $retry ? null : old($key);
    $contractValue = fn ($contract, $key, $value) => $retry === $contract->id ? old($key, $value) : $value;
    $money = fn ($value) => '$' . number_format((float) $value, 2);
@endphp

@include('finance.partials.flash')

<div class="finance-agenda agenda-rentals">
@if ($retry && $errors->any())
    <a class="btn btn-outline-primary mb-3" href="#rental-contract-{{ $retry }}-person_name">Volver al contrato en edición</a>
@endif
<div class="row align-items-center mb-3 agenda-heading">
    <div class="col-md-6">
        <h1 class="h4 mb-0 fw-semibold">San Juan</h1>
    </div>
    <div class="col-md-6">
        <a href="#contratos" class="btn btn-outline-primary agenda-shortcut" hidden><i data-lucide="files" aria-hidden="true"></i>Contratos</a>
        <a href="#nuevo-contrato" class="btn btn-primary agenda-shortcut" hidden><i data-lucide="plus" aria-hidden="true"></i>Nuevo contrato</a>
        <form method="GET" action="{{ route('finance.san-juan.index') }}" class="d-flex justify-content-md-end gap-2">
            <input type="month" name="month" aria-label="Mes de San Juan" class="form-control" style="max-width: 180px" value="{{ $monthValue }}">
            <button class="btn btn-outline-primary" type="submit">
                <i data-lucide="calendar-search" class="me-1"></i>Ver
            </button>
        </form>
    </div>
</div>

<div class="row agenda-metrics">
    <div class="col-xl-4 col-md-6">
        <div class="card agenda-feature">
            <div class="card-body">
                <p class="mb-2 card-title">Rentas recibidas</p>
                <h4 class="agenda-number fw-bold text-success mb-0">{{ $money($summary['rent_income']) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="card">
            <div class="card-body">
                <p class="mb-2 card-title">Egresos San Juan</p>
                <h4 class="agenda-number fw-bold text-danger mb-0">{{ $money($summary['san_juan_expenses']) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="card">
            <div class="card-body">
                <p class="mb-2 card-title">Utilidad</p>
                <h4 class="agenda-number fw-bold {{ $summary['san_juan_utility'] >= 0 ? 'text-success' : 'text-danger' }} mb-0">{{ $money($summary['san_juan_utility']) }}</h4>
            </div>
        </div>
    </div>
</div>

<div class="row agenda-template">
    <div class="col-xl-4 col-md-6">
        <div class="card">
            <div class="card-body">
                <p class="mb-2 card-title">Plantilla mensual de rentas</p>
                <h4 class="agenda-number fw-bold text-primary mb-0">{{ $money($rentalTemplateTotals['monthly_expected'] ?? 0) }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="card">
            <div class="card-body">
                <p class="mb-2 card-title">Rentas activas</p>
                <h4 class="agenda-number fw-bold text-success mb-0">{{ $rentalTemplateTotals['active_count'] ?? 0 }}</h4>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="card">
            <div class="card-body">
                <p class="mb-2 card-title">Rentas inactivas</p>
                <h4 class="agenda-number fw-bold text-muted mb-0">{{ $rentalTemplateTotals['inactive_count'] ?? 0 }}</h4>
            </div>
        </div>
    </div>
</div>

<div class="row agenda-reports">
    <div class="col-xl-7">
        <div class="card h-100" id="rentas-del-mes" tabindex="-1">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Detalle de rentas del mes</h2>
                <a class="btn btn-sm btn-outline-primary agenda-shortcut" hidden href="{{ route('finance.expected-incomes.index', ['month' => $monthValue]) }}#ingresos-del-mes">
                    Revisar cobros<i data-lucide="arrow-up-right" aria-hidden="true"></i>
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive agenda-grid rent-list">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Inquilino</th>
                                <th>Cuarto</th>
                                <th class="text-end">Esperado</th>
                                <th class="text-end">Recibido</th>
                                <th class="text-end">Pendiente</th>
                                <th class="text-end">Abonos</th>
                                <th>Relacionado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rentalDetailRows as $row)
                                @php
                                    $paymentDisplayCount = ($row['payment_count'] ?? 0) ?: $row['related_movements']->count();
                                @endphp
                                <tr>
                                    <td><span class="agenda-label" hidden>Inquilino</span>{{ $row['person'] }}</td>
                                    <td><span class="agenda-label" hidden>Cuarto</span>{{ $row['room'] ?? '-' }}</td>
                                    <td class="text-end"><span class="agenda-label" hidden>Esperado</span>{{ $money($row['expected']) }}</td>
                                    <td class="text-end text-success"><span class="agenda-label" hidden>Recibido</span>{{ $money($row['received']) }}</td>
                                    <td class="text-end {{ $row['pending'] > 0 ? 'text-warning' : 'text-success' }}"><span class="agenda-label" hidden>Pendiente</span>{{ $money($row['pending']) }}</td>
                                    <td class="text-end"><span class="agenda-label" hidden>Abonos</span>{{ $paymentDisplayCount }}</td>
                                    <td><span class="agenda-label" hidden>Relacionado</span>
                                        @if ($row['related_movements']->isNotEmpty())
                                            <span class="badge badge-soft-success">{{ $row['related_movements']->count() }} {{ $row['related_movements']->count() === 1 ? 'movimiento' : 'movimientos' }}</span>
                                            <div class="text-muted small">
                                                {{ $row['related_movements']->take(2)->map(fn ($movement) => $movement->happened_on->format('Y-m-d') . ' ' . $money($movement->amount))->implode(' · ') }}
                                            </div>
                                        @else
                                            <span class="badge badge-soft-warning">Sin pago ligado por persona</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">Sin rentas activas</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Egresos por concepto</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive agenda-grid rent-expenses">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Concepto</th>
                                <th class="text-end">Movs</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($expenseConceptRows as $row)
                                <tr>
                                    <td>{{ $row['concept'] }}</td>
                                    <td class="text-end">{{ $row['count'] }}</td>
                                    <td class="text-end text-danger">{{ $money($row['amount']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">Sin egresos San Juan</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Movimientos anidados por relación</h2>
            </div>
            <div class="card-body">
                @forelse ($movementRelationGroups as $group)
                    <details class="border rounded p-3 mb-2" @if ($loop->first) open @endif>
                        <summary class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span class="fw-semibold"><i class="agenda-chevron" data-lucide="chevron-down" aria-hidden="true" hidden></i>{{ $group['label'] }}</span>
                            <span class="d-flex flex-wrap gap-2">
                                <span class="badge badge-soft-secondary">{{ $group['count'] }} movs</span>
                                <span class="badge badge-soft-success">Ingresos {{ $money($group['income']) }}</span>
                                <span class="badge badge-soft-danger">Egresos {{ $money($group['expenses']) }}</span>
                                <span class="badge {{ $group['net'] >= 0 ? 'badge-soft-success' : 'badge-soft-danger' }}">Utilidad {{ $money($group['net']) }}</span>
                            </span>
                        </summary>
                        <div class="table-responsive mt-3 agenda-grid rent-group">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Movimiento</th>
                                        <th>Cuenta</th>
                                        <th>Categoría</th>
                                        <th class="text-end">Monto</th>
                                        <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($group['movements'] as $movement)
                                        <tr>
                                            <td><span class="agenda-label" hidden>Fecha</span>{{ $movement->happened_on->format('Y-m-d') }}</td>
                                            <td><span class="agenda-label" hidden>Movimiento</span>
                                                {{ $movement->description }}
                                                @if ($movement->notes)
                                                    <div class="text-muted small">{{ $movement->notes }}</div>
                                                @endif
                                            </td>
                                            <td><span class="agenda-label" hidden>Cuenta</span>{{ $movement->account?->name ?? '-' }}</td>
                                            <td><span class="agenda-label" hidden>Categoría</span>{{ $movement->category?->name ?? '-' }}</td>
                                            <td class="text-end {{ $movement->movement_type === 'expense' ? 'text-danger' : 'text-success' }}"><span class="agenda-label" hidden>Monto</span>{{ $money($movement->amount) }}</td>
                                            <td class="text-end">
                                                <div class="d-inline-flex align-items-center gap-2 agenda-actions">
                                                    <a href="{{ route('finance.movements.index', ['month' => $monthValue, 'q' => $movement->description]) }}" class="btn btn-sm btn-outline-secondary" title="Ver movimiento en historial" aria-label="Ver {{ $movement->description }} en el historial">
                                                        <i data-lucide="eye" class="me-1"></i>Ver
                                                    </a>
                                                    <a href="{{ route('finance.movements.edit', ['movement' => $movement, 'month' => $monthValue]) }}" class="btn btn-sm btn-outline-primary" title="Editar movimiento" aria-label="Editar {{ $movement->description }}">
                                                        <i data-lucide="pencil" class="me-1"></i>Editar
                                                    </a>
                                                    <form method="POST" action="{{ route('finance.movements.destroy', $movement) }}" onsubmit="return confirm('¿Eliminar este movimiento de San Juan? Podrás deshacerlo durante 2 minutos.')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar con deshacer de 2 minutos" aria-label="Eliminar {{ $movement->description }}">
                                                            <i data-lucide="trash-2" class="me-1"></i>Eliminar
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @empty
                    <p class="text-muted mb-0">Sin movimientos relacionados.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Resumen por persona</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive agenda-grid rent-people">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Persona</th>
                                <th class="text-end">Ingresos</th>
                                <th class="text-end">Egresos</th>
                                <th class="text-end">Utilidad</th>
                                <th class="text-end">Movs</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($personMovementRows as $row)
                                <tr>
                                    <td><span class="agenda-label" hidden>Persona</span>{{ $row['person'] }}</td>
                                    <td class="text-end text-success"><span class="agenda-label" hidden>Ingresos</span>{{ $money($row['income']) }}</td>
                                    <td class="text-end text-danger"><span class="agenda-label" hidden>Egresos</span>{{ $money($row['expenses']) }}</td>
                                    <td class="text-end {{ $row['net'] >= 0 ? 'text-success' : 'text-danger' }}"><span class="agenda-label" hidden>Utilidad</span>{{ $money($row['net']) }}</td>
                                    <td class="text-end"><span class="agenda-label" hidden>Movs</span>{{ $row['count'] }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Sin movimientos por persona</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card agenda-form" id="nuevo-contrato" tabindex="-1">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Nuevo contrato de renta</h2>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('finance.san-juan.rentals.store') }}">
                    @csrf
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label" for="rental-new-person_name">Inquilino</label>
                            <input type="text" maxlength="255" id="rental-new-person_name" name="person_name" class="form-control" value="{{ $newValue('person_name') }}" required>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label" for="rental-new-room">Cuarto</label>
                            <input type="text" maxlength="255" id="rental-new-room" name="room" class="form-control" value="{{ $newValue('room') }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="rental-new-expected_amount">Renta</label>
                            <input type="number" inputmode="decimal" id="rental-new-expected_amount" name="expected_amount" class="form-control" step="0.01" min="0" value="{{ $newValue('expected_amount') }}" required>
                        </div>
                        <div class="col-md-1 contract-day">
                            <label class="form-label" for="rental-new-due_day">Día<span class="agenda-action-name" hidden> de cobro</span></label>
                            <input type="number" name="due_day" id="rental-new-due_day" class="form-control" min="1" max="31" value="{{ $newValue('due_day') }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="rental-new-starts_on">Inicio</label>
                            <input type="date" id="rental-new-starts_on" name="starts_on" class="form-control" value="{{ $newValue('starts_on') }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="rental-new-ends_on">Fin</label>
                            <input type="date" id="rental-new-ends_on" name="ends_on" class="form-control" value="{{ $newValue('ends_on') }}">
                        </div>
                        <div class="col-12 order-1">
                            <label class="form-label" for="rental-new-notes">Notas</label>
                            <input type="text" id="rental-new-notes" name="notes" class="form-control" value="{{ $newValue('notes') }}">
                        </div>
                        <div class="col-md-1 d-flex justify-content-end contract-add">
                            <button type="submit" class="btn btn-primary" aria-label="Agregar contrato">
                                <i data-lucide="plus" aria-hidden="true"></i><span class="agenda-action-name" hidden>Agregar contrato</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card" id="contratos" tabindex="-1">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h2 class="h4 card-title mb-0">Plantilla de rentas</h2>
                <span class="badge badge-soft-primary">{{ $rentalContracts->count() }} {{ $rentalContracts->count() === 1 ? 'contrato' : 'contratos' }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive agenda-grid rent-contracts">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Inquilino</th>
                                <th>Cuarto</th>
                                <th class="text-end">Renta</th>
                                <th>Día cobro</th>
                                <th>Inicio</th>
                                <th>Fin</th>
                                <th>Estado</th>
                                <th>Notas</th>
                                <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rentalContracts as $contract)
                                @php
                                    $formId = 'rental-contract-' . $contract->id;
                                    $active = $contractValue($contract, 'is_active', $contract->is_active);
                                @endphp
                                <tr data-rental-contract="{{ $contract->id }}">
                                    <td style="min-width: 190px;">
                                        <form id="{{ $formId }}" method="POST" action="{{ route('finance.san-juan.rentals.update', $contract) }}">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="_rental_contract_id" value="{{ $contract->id }}">
                                            <input type="hidden" name="is_active" value="0">
                                        </form>
                                        <label class="agenda-label" hidden for="{{ $formId }}-person_name">Inquilino</label>
                                        <input form="{{ $formId }}" type="text" maxlength="255" id="{{ $formId }}-person_name" name="person_name" class="form-control form-control-sm" value="{{ $contractValue($contract, 'person_name', $contract->person?->name) }}" required>
                                    </td>
                                    <td style="min-width: 90px;">
                                        <label class="agenda-label" hidden for="{{ $formId }}-room">Cuarto</label>
                                        <input form="{{ $formId }}" type="text" maxlength="255" id="{{ $formId }}-room" name="room" class="form-control form-control-sm" value="{{ $contractValue($contract, 'room', $contract->room) }}">
                                    </td>
                                    <td style="min-width: 130px;">
                                        <label class="agenda-label" hidden for="{{ $formId }}-expected_amount">Renta</label>
                                        <input form="{{ $formId }}" type="number" inputmode="decimal" id="{{ $formId }}-expected_amount" name="expected_amount" class="form-control form-control-sm text-end" step="0.01" min="0" value="{{ $contractValue($contract, 'expected_amount', $contract->expected_amount) }}" required>
                                    </td>
                                    <td style="min-width: 95px;">
                                        <label class="agenda-label" hidden for="{{ $formId }}-due_day">Día de cobro</label>
                                        <input form="{{ $formId }}" type="number" id="{{ $formId }}-due_day" name="due_day" class="form-control form-control-sm" min="1" max="31" value="{{ $contractValue($contract, 'due_day', $contract->due_day) }}">
                                    </td>
                                    <td style="min-width: 150px;">
                                        <label class="agenda-label" hidden for="{{ $formId }}-starts_on">Inicio</label>
                                        <input form="{{ $formId }}" type="date" id="{{ $formId }}-starts_on" name="starts_on" class="form-control form-control-sm" value="{{ $contractValue($contract, 'starts_on', $contract->starts_on?->format('Y-m-d')) }}">
                                    </td>
                                    <td style="min-width: 150px;">
                                        <label class="agenda-label" hidden for="{{ $formId }}-ends_on">Fin</label>
                                        <input form="{{ $formId }}" type="date" id="{{ $formId }}-ends_on" name="ends_on" class="form-control form-control-sm" value="{{ $contractValue($contract, 'ends_on', $contract->ends_on?->format('Y-m-d')) }}">
                                    </td>
                                    <td>
                                        <div class="form-check form-switch">
                                            <input form="{{ $formId }}" class="form-check-input" type="checkbox" value="1" name="is_active" id="contract-active-{{ $contract->id }}" @checked($active)>
                                            <label class="form-check-label" for="contract-active-{{ $contract->id }}">{{ $active ? 'Activo' : 'Inactivo' }}</label>
                                        </div>
                                    </td>
                                    <td style="min-width: 220px;">
                                        <label class="agenda-label" hidden for="{{ $formId }}-notes">Notas</label>
                                        <input form="{{ $formId }}" type="text" id="{{ $formId }}-notes" name="notes" class="form-control form-control-sm" value="{{ $contractValue($contract, 'notes', $contract->notes) }}">
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center gap-2 agenda-actions">
                                            <button form="{{ $formId }}" type="submit" class="btn btn-sm btn-success" title="Guardar contrato" aria-label="Guardar contrato de {{ $contract->person?->name }}">
                                                <i data-lucide="save" aria-hidden="true"></i><span class="agenda-action-name" hidden>Guardar</span>
                                            </button>
                                            <form method="POST" action="{{ route('finance.san-juan.rentals.destroy', $contract) }}" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar renta de la plantilla" aria-label="Eliminar contrato de {{ $contract->person?->name }}">
                                                    <i data-lucide="trash-2" aria-hidden="true"></i><span class="agenda-action-name" hidden>Eliminar</span>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">Sin contratos de renta</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Movimientos San Juan</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive agenda-grid rent-history">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Descripción</th>
                                <th>Persona</th>
                                <th>Tipo</th>
                                <th>Cuenta</th>
                                <th>Categoría</th>
                                <th>Relacionado</th>
                                <th class="text-end">Monto</th>
                                <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($movements as $movement)
                                <tr>
                                    <td><span class="agenda-label" hidden>Fecha</span>{{ $movement->happened_on->format('Y-m-d') }}</td>
                                    <td><span class="agenda-label" hidden>Descripción</span>
                                        {{ $movement->description }}
                                        @if ($movement->notes)
                                            <div class="text-muted small">{{ $movement->notes }}</div>
                                        @endif
                                    </td>
                                    <td><span class="agenda-label" hidden>Persona</span>{{ $movement->person?->name ?? '-' }}</td>
                                    <td><span class="agenda-label" hidden>Tipo</span>
                                        @if ($movement->is_rent)
                                            <span class="badge badge-soft-success">Renta</span>
                                        @elseif ($movement->is_san_juan)
                                            <span class="badge badge-soft-danger">SNJ</span>
                                        @else
                                            {{ \App\Support\FinanceLabels::movementType($movement->movement_type) }}
                                        @endif
                                    </td>
                                    <td><span class="agenda-label" hidden>Cuenta</span>{{ $movement->account?->name ?? '-' }}</td>
                                    <td><span class="agenda-label" hidden>Categoría</span>{{ $movement->category?->name ?? '-' }}</td>
                                    <td><span class="agenda-label" hidden>Relacionado</span>
                                        @if ($movement->is_rent && $movement->person)
                                            <span class="badge badge-soft-success">Inquilino</span>
                                        @elseif ($movement->person)
                                            <span class="badge badge-soft-primary">Persona</span>
                                        @elseif ($movement->category)
                                            <span class="badge badge-soft-secondary">Concepto</span>
                                        @else
                                            <span class="text-muted">Manual</span>
                                        @endif
                                    </td>
                                    <td class="text-end {{ $movement->movement_type === 'expense' ? 'text-danger' : 'text-success' }}"><span class="agenda-label" hidden>Monto</span>{{ $money($movement->amount) }}</td>
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center gap-2 agenda-actions">
                                            <a href="{{ route('finance.movements.index', ['month' => $monthValue, 'q' => $movement->description]) }}" class="btn btn-sm btn-outline-secondary" title="Ver movimiento en historial" aria-label="Ver {{ $movement->description }} en el historial">
                                                <i data-lucide="eye" class="me-1"></i>Ver
                                            </a>
                                            <a href="{{ route('finance.movements.edit', ['movement' => $movement, 'month' => $monthValue]) }}" class="btn btn-sm btn-outline-primary" title="Editar movimiento" aria-label="Editar {{ $movement->description }}">
                                                <i data-lucide="pencil" class="me-1"></i>Editar
                                            </a>
                                            <form method="POST" action="{{ route('finance.movements.destroy', $movement) }}" onsubmit="return confirm('¿Eliminar este movimiento de San Juan? Podrás deshacerlo durante 2 minutos.')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar con deshacer de 2 minutos" aria-label="Eliminar {{ $movement->description }}">
                                                    <i data-lucide="trash-2" class="me-1"></i>Eliminar
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">Sin movimientos</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<script>
    document.getElementById('contratos').addEventListener('change', ({ target }) => {
        if (target.matches('input[type="checkbox"][name="is_active"]')) {
            target.labels[0].textContent = target.checked ? 'Activo' : 'Inactivo';
        }
    });
</script>
@endsection
