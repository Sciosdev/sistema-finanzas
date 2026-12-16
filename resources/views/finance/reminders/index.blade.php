@extends('layouts.vertical', ['title' => 'Recordatorios'])

@section('content')
@php
    $money = fn ($value) => $value === null || $value === '' ? '-' : '$' . number_format((float) $value, 2);
    $editing = (bool) $editReminder;
    $formReminder = $editReminder;
    $reminderService = app(\App\Services\Finance\FinanceReminderService::class);
    $pending = $reminders->where('status', 'pending');
    $today = today();
    $overdue = $pending->filter(fn ($item) => $item->due_date->lt($today));
    $inWindow = $pending->filter(fn ($item) => $reminderService->isSoon($item))->keyBy('id');
    $first = $pending->first();
    $statusLabel = fn ($status) => match ($status) {
        'done' => 'Hecho',
        'skipped' => 'Omitido',
        default => 'Pendiente',
    };
@endphp

@include('finance.partials.flash')

<div class="finance-agenda agenda-reminders">
<div class="row align-items-center mb-3 agenda-heading">
    <div class="col-md-8">
        <h1 class="h4 mb-0 fw-semibold">Recordatorios</h1>
        <p class="text-muted mb-0">Refrendos, verificaciones, pagos recurrentes y otras fechas importantes.</p>
    </div>
    <div class="col-md-4 text-md-end mt-2 mt-md-0">
        <a href="#lista-recordatorios" class="btn btn-outline-primary agenda-shortcut" hidden><i data-lucide="list" aria-hidden="true"></i>Ver lista</a>
        <a href="{{ route('finance.operations.index') }}" class="btn btn-outline-primary">
            <i data-lucide="settings-2" class="me-1"></i>Operación
        </a>
    </div>
</div>

@if (! in_array($status, ['done', 'skipped'], true))
    <div class="row agenda-metrics" hidden>
        <div>
            <div class="card agenda-feature">
                <div class="card-body">
                    <h2 class="card-title mb-2">Primero en la lista</h2>
                    @if ($first)
                        <time datetime="{{ $first->due_date->toDateString() }}" class="agenda-number">{{ $first->due_date->translatedFormat('j M Y') }}</time>
                        <a href="#recordatorio-{{ $first->id }}">{{ $first->title }}</a>
                    @else
                        <span class="agenda-number">Sin pendientes</span>
                    @endif
                </div>
            </div>
        </div>
        <div>
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title mb-2">Vencidos</h2>
                    <strong class="agenda-number {{ $overdue->isNotEmpty() ? 'text-danger' : '' }}">{{ $overdue->count() }}</strong>
                    <span class="text-muted">Antes de hoy</span>
                </div>
            </div>
        </div>
        <div>
            <div class="card">
                <div class="card-body">
                    <h2 class="card-title mb-2">En aviso</h2>
                    <strong class="agenda-number">{{ $inWindow->count() }}</strong>
                    <span class="text-muted">Dentro del plazo de aviso</span>
                </div>
            </div>
        </div>
    </div>
@endif

<div class="card agenda-form" id="formulario-recordatorio" tabindex="-1">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">{{ $editing ? 'Editar recordatorio' : 'Nuevo recordatorio' }}</h2>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ $editing ? route('finance.reminders.update', $formReminder) : route('finance.reminders.store') }}">
            @csrf
            @if ($editing)
                @method('PUT')
                @if ($formReminder->status !== 'pending' && $formReminder->recurrence !== 'none')
                    <div class="form-check mb-3">
                        <input type="hidden" name="reopen_once" value="0">
                        <input type="checkbox" class="form-check-input" id="reminder-reopen-once" name="reopen_once" value="1" @checked(old('reopen_once', true)) aria-describedby="reminder-reopen-help">
                        <label class="form-check-label" for="reminder-reopen-once">Si vuelvo a Pendiente, reabrir solo esta fecha</label>
                        <div id="reminder-reopen-help" class="form-text">Esta fecha quedará como «Una sola vez». Los avisos posteriores se conservan. Desmarca la opción si quieres iniciar otra serie.</div>
                    </div>
                @endif
            @endif

            <div class="row g-3">
                <div class="col-xl-4 col-md-6 reminder-title">
                    <label class="form-label" for="reminder-title">Título</label>
                    <input type="text" id="reminder-title" name="title" class="form-control" required maxlength="255" value="{{ old('title', $formReminder?->title) }}" placeholder="Refrendo carro, Verificación moto...">
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="reminder-reminder_type">Tipo</label>
                    <select id="reminder-reminder_type" name="reminder_type" class="form-select" required>
                        @foreach ($types as $value => $label)
                            <option value="{{ $value }}" @selected(old('reminder_type', $formReminder?->reminder_type ?? 'other') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="reminder-vehicle_type">Vehículo</label>
                    <select id="reminder-vehicle_type" name="vehicle_type" class="form-select">
                        <option value="">No aplica</option>
                        @foreach ($vehicles as $value => $label)
                            <option value="{{ $value }}" @selected(old('vehicle_type', $formReminder?->vehicle_type) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="reminder-due_date">Fecha</label>
                    <input type="date" id="reminder-due_date" name="due_date" class="form-control" required value="{{ old('due_date', $formReminder?->due_date?->format('Y-m-d') ?? now()->toDateString()) }}">
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="reminder-amount">Monto estimado</label>
                    <input type="number" id="reminder-amount" name="amount" class="form-control" step="0.01" min="0" inputmode="decimal" max="999999999.99" value="{{ old('amount', $formReminder?->amount) }}">
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="reminder-recurrence">Recurrencia</label>
                    <select id="reminder-recurrence" name="recurrence" class="form-select" required>
                        @foreach ($recurrences as $value => $label)
                            <option value="{{ $value }}" @selected(old('recurrence', $formReminder?->recurrence ?? 'none') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-md-6">
                    <label class="form-label" for="reminder-notify_days_before">Avisar días antes</label>
                    <input type="number" id="reminder-notify_days_before" name="notify_days_before" class="form-control" min="0" max="365" required value="{{ old('notify_days_before', $formReminder?->notify_days_before ?? 15) }}">
                </div>
                @if ($editing)
                    <div class="col-xl-2 col-md-6 reminder-state">
                        <label class="form-label" for="reminder-status">Estado</label>
                        <select id="reminder-status" name="status" class="form-select">
                            <option value="pending" @selected(old('status', $formReminder?->status) === 'pending')>Pendiente</option>
                            <option value="done" @selected(old('status', $formReminder?->status) === 'done')>Hecho</option>
                            <option value="skipped" @selected(old('status', $formReminder?->status) === 'skipped')>Omitido</option>
                        </select>
                    </div>
                @endif
                <div class="col-xl-{{ $editing ? '4' : '6' }} col-md-12 reminder-notes">
                    <label class="form-label" for="reminder-notes">Notas</label>
                    <input type="text" id="reminder-notes" name="notes" class="form-control" value="{{ old('notes', $formReminder?->notes) }}" placeholder="Lugar, placas, folio, comentario...">
                </div>
                <div class="col-xl-2 col-md-12 d-flex align-items-end justify-content-end gap-2 reminder-save">
                    @if ($editing)
                        <a href="{{ route('finance.reminders.index', ['status' => $status]) }}" class="btn btn-outline-secondary">Cancelar</a>
                    @endif
                    <button type="submit" class="btn btn-primary">
                        <i data-lucide="save" class="me-1"></i>{{ $editing ? 'Guardar' : 'Agregar' }}
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="card" id="lista-recordatorios" tabindex="-1">
    <div class="card-header d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <h2 class="h4 card-title mb-0">Listado <span class="badge badge-soft-secondary">{{ $reminders->count() }}</span></h2>
        <form method="GET" action="{{ route('finance.reminders.index') }}" class="d-flex gap-2">
            <select name="status" aria-label="Filtrar por estado" class="form-select form-select-sm" style="width: 160px;">
                <option value="pending" @selected($status === 'pending')>Pendientes</option>
                <option value="done" @selected($status === 'done')>Hechos</option>
                <option value="skipped" @selected($status === 'skipped')>Omitidos</option>
                <option value="all" @selected($status === 'all')>Todos</option>
            </select>
            <button class="btn btn-sm btn-outline-primary" type="submit">
                <i data-lucide="filter" class="me-1"></i>Filtrar
            </button>
        </form>
    </div>
    <div class="card-body p-0">
        @if ($pending->contains(fn ($item) => $item->recurrence !== 'none'))
            <p class="small text-muted mb-0 px-3 py-2">En recordatorios recurrentes, marcar como hecho u omitir esta fecha genera la siguiente.</p>
        @endif
        <div class="table-responsive agenda-grid reminders-list">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Recordatorio</th>
                        <th>Tipo</th>
                        <th>Vehículo</th>
                        <th>Aviso</th>
                        <th>Recurrencia</th>
                        <th class="text-end">Monto</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reminders as $reminder)
                        <tr id="recordatorio-{{ $reminder->id }}" tabindex="-1">
                            <td><time datetime="{{ $reminder->due_date->toDateString() }}">{{ $reminder->due_date->format('Y-m-d') }}</time></td>
                            <td>
                                {{ $reminder->title }}
                                @if ($reminder->notes)
                                    <div class="text-muted small">{{ $reminder->notes }}</div>
                                @endif
                            </td>
                            <td><span class="agenda-label" hidden>Tipo</span>{{ $types[$reminder->reminder_type] ?? $reminder->reminder_type }}</td>
                            <td><span class="agenda-label" hidden>Vehículo</span>{{ $reminder->vehicle_type ? ($vehicles[$reminder->vehicle_type] ?? $reminder->vehicle_type) : '-' }}</td>
                            <td>
                                @if ($reminder->status === 'pending')
                                    <span class="badge {{ \App\Support\FinanceLabels::dueBadgeClass($reminder->due_date, $reminder->status) }}">
                                        {{ \App\Support\FinanceLabels::dueLabel($reminder->due_date) }}
                                    </span>
                                    @if ($inWindow->has($reminder->id))
                                        <span class="small text-muted d-block">En aviso</span>
                                    @endif
                                @else
                                    <span class="text-muted">Sin aviso</span>
                                @endif
                            </td>
                            <td><span class="agenda-label" hidden>Recurrencia</span>{{ $recurrences[$reminder->recurrence] ?? $reminder->recurrence }}</td>
                            <td class="text-end"><span class="agenda-label" hidden>Monto estimado</span>{{ $money($reminder->amount) }}</td>
                            <td>
                                <span class="agenda-label" hidden>Estado</span>{{ $statusLabel($reminder->status) }}
                                @if ($reminder->status === 'done' && $reminder->completed_on)
                                    <time class="text-muted small d-block" datetime="{{ $reminder->completed_on->toDateString() }}">{{ $reminder->completed_on->format('d/m/Y') }}</time>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1 agenda-actions">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('finance.reminders.index', ['edit' => $reminder->id, 'status' => $status]) }}#formulario-recordatorio" title="Editar" aria-label="Editar {{ $reminder->title }}">
                                        <i data-lucide="pencil" aria-hidden="true"></i><span hidden>Editar</span>
                                    </a>
                                    @if ($reminder->status === 'pending')
                                        <form method="POST" action="{{ route('finance.reminders.complete', $reminder) }}">
                                            @csrf
                                            <input type="hidden" name="completed_on" value="{{ now()->toDateString() }}">
                                            <button type="submit" class="btn btn-sm btn-success" title="Marcar hecho" aria-label="Marcar como hecho {{ $reminder->title }}">
                                                <i data-lucide="check" aria-hidden="true"></i><span hidden>Hecho</span>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('finance.reminders.skip', $reminder) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Omitir" aria-label="Omitir {{ $reminder->title }}">
                                                <i data-lucide="x" aria-hidden="true"></i><span hidden>Omitir</span>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Sin recordatorios para este filtro.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
@endsection
