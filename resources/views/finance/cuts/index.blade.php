@extends('layouts.vertical', ['title' => 'Cortes'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $breakdowns = collect($reconciliations)->map(function (array $rows) {
        return [
            'rows' => $rows,
            'mismatches' => collect($rows)->filter(fn ($row) => abs($row['difference']) > 0.01)->count(),
        ];
    });
@endphp

@include('finance.partials.flash')

<div class="finance-cuts">
<div class="row align-items-center mb-3 cuts-heading">
    <div class="col-md-6">
        <h1 class="h4 mb-0 fw-semibold">Cortes diarios</h1>
    </div>
    <div class="col-md-6">
        <form method="GET" action="{{ route('finance.cuts.index') }}" class="d-flex justify-content-md-end gap-2">
            <input type="month" name="month" aria-label="Mes del historial" class="form-control" style="max-width: 180px" value="{{ $monthValue }}">
            <button class="btn btn-outline-primary" type="submit">
                <i data-lucide="calendar-search" class="me-1"></i>Ver
            </button>
        </form>
    </div>
</div>

@include('finance.partials.money-overview')

<section class="card cut-entry">
    <div class="card-header">
        <h2 class="card-title mb-0">Nuevo corte</h2>
        <a href="#historial-cortes" class="cut-link" hidden>Ver historial <i data-lucide="arrow-down" aria-hidden="true"></i></a>
    </div>
    <div class="card-body">
        @include('finance.partials.cut-form')
    </div>
</section>

<section class="card cut-history" id="historial-cortes" tabindex="-1">
    <div class="card-header">
        <h2 class="card-title mb-0">Historial de cortes</h2>
        <span class="cut-period" hidden>{{ ucfirst(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $monthValue)->translatedFormat('F Y')) }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive d-none d-md-block" role="region" aria-label="Cortes del mes" tabindex="0">
            <table class="table table-hover mb-0" aria-label="Historial de cortes">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th class="text-end">Saldo proyectado</th>
                        <th class="text-end">Tarjetas</th>
                        <th class="text-end">Efectivo</th>
                        <th class="text-end">Saldo real</th>
                        <th class="text-end">Diferencia de conciliación</th>
                        <th class="text-end">Obligaciones pendientes</th>
                        <th class="text-end">Saldo disponible después de obligaciones</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cuts as $cut)
                        @php($detail = $breakdowns[$cut->id] ?? ['rows' => [], 'mismatches' => 0])
                        <tr>
                            <td>
                                <button type="button" class="btn btn-sm btn-link p-0 me-1 align-baseline cut-toggle" data-bs-toggle="collapse" data-bs-target="#cut-detail-{{ $cut->id }}" aria-expanded="false" aria-controls="cut-detail-{{ $cut->id }}" aria-label="Diferencia por cuenta del {{ $cut->cut_date->format('d/m/Y') }}" title="Ver diferencia por cuenta">
                                    <i data-lucide="chevron-down" class="fs-16" aria-hidden="true"></i>
                                </button>
                                {{ $cut->cut_date->format('Y-m-d') }}
                                @if ($detail['mismatches'])
                                    <span class="badge badge-soft-danger ms-1">{{ $detail['mismatches'] }} {{ $detail['mismatches'] === 1 ? 'descuadre' : 'descuadres' }}</span>
                                @endif
                            </td>
                            <td class="text-end">{{ $money($cut->expected_leftover) }}</td>
                            <td class="text-end">{{ $money($cut->cards_amount) }}</td>
                            <td class="text-end">{{ $money($cut->cash_amount) }}</td>
                            <td class="text-end">{{ $money($cut->real_total) }}</td>
                            <td class="text-end {{ abs((float) $cut->difference) <= 0.01 ? 'text-success' : 'text-danger' }}">{{ $money($cut->difference) }}</td>
                            <td class="text-end">{{ $money($cut->pending_payments) }}</td>
                            <td class="text-end {{ (float) $cut->amount_missing < 0 ? 'text-danger' : 'text-success' }}">{{ $money($cut->amount_missing) }}</td>
                            <td>
                                <span class="badge {{ $cut->status === 'ok' ? 'badge-soft-success' : 'badge-soft-danger' }}">
                                    {{ $cut->status === 'ok' ? 'Cuadra' : 'Revisar' }}
                                </span>
                            </td>
                        </tr>
                        <tr class="cut-detail-row">
                            <td colspan="9" class="p-0 border-0">
                                <div class="collapse" id="cut-detail-{{ $cut->id }}">
                                    <div class="p-3 bg-body-tertiary">
                                        @if (empty($detail['rows']))
                                            <p class="text-muted mb-0 small">
                                                <i data-lucide="flag" class="me-1"></i>Este corte no tiene saldos por cuenta.
                                            </p>
                                        @else
                                            <h3 class="h6 mb-2">Diferencia por cuenta</h3>
                                            <table class="table table-sm mb-0" aria-label="Diferencia por cuenta del {{ $cut->cut_date->format('d/m/Y') }}">
                                                <thead>
                                                    <tr>
                                                        <th>Cuenta</th>
                                                        <th class="text-end">Esperado</th>
                                                        <th class="text-end">Declarado</th>
                                                        <th class="text-end">Diferencia</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($detail['rows'] as $row)
                                                        @php($diff = (float) $row['difference'])
                                                        @php($cuadra = abs($diff) <= 0.01)
                                                        <tr>
                                                            <td>
                                                                <span class="rounded-circle d-inline-block me-1" style="width: 10px; height: 10px; background: {{ preg_match('/^#[0-9a-f]{6}$/i', $row['color'] ?? '') ? $row['color'] : '#4d5761' }}"></span>
                                                                {{ $row['name'] }}
                                                                @unless ($row['has_baseline']) <small class="text-muted d-block">Desde el saldo inicial</small> @endunless
                                                            </td>
                                                            <td class="text-end">{{ $money($row['expected']) }}</td>
                                                            <td class="text-end">{{ $money($row['real']) }}</td>
                                                            <td class="text-end fw-semibold {{ $cuadra ? 'text-success' : ($diff < 0 ? 'text-danger' : 'text-warning') }}">
                                                                {{ $cuadra ? 'Cuadra' : (($diff < 0 ? 'Falta ' : 'Sobra ') . $money(abs($diff))) }}
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">Sin cortes</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Vista móvil: una tarjeta por corte con su desglose por cuenta. --}}
        <div class="d-md-none finance-mobile-list">
            @forelse ($cuts as $cut)
                @php($detail = $breakdowns[$cut->id] ?? ['rows' => [], 'mismatches' => 0])
                <div class="finance-mobile-row px-3 py-3 border-bottom">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div class="fw-semibold">
                            {{ $cut->cut_date->format('Y-m-d') }}
                            @if ($detail['mismatches'])
                                <span class="badge badge-soft-danger ms-1">{{ $detail['mismatches'] }} {{ $detail['mismatches'] === 1 ? 'descuadre' : 'descuadres' }}</span>
                            @endif
                        </div>
                        <span class="badge {{ $cut->status === 'ok' ? 'badge-soft-success' : 'badge-soft-danger' }}">
                            {{ $cut->status === 'ok' ? 'Cuadra' : 'Revisar' }}
                        </span>
                    </div>
                    <div class="row g-2 small">
                        <div class="col-6"><span class="text-muted">Saldo real</span><div class="fw-semibold">{{ $money($cut->real_total) }}</div></div>
                        <div class="col-6">
                            <span class="text-muted">Diferencia</span>
                            <div class="fw-semibold {{ abs((float) $cut->difference) <= 0.01 ? 'text-success' : 'text-danger' }}">{{ $money($cut->difference) }}</div>
                        </div>
                        <div class="col-6"><span class="text-muted">Obligaciones</span><div>{{ $money($cut->pending_payments) }}</div></div>
                        <div class="col-6">
                            <span class="text-muted">Disponible</span>
                            <div class="{{ (float) $cut->amount_missing < 0 ? 'text-danger' : 'text-success' }}">{{ $money($cut->amount_missing) }}</div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-link p-0 mt-2 cut-toggle" data-bs-toggle="collapse" data-bs-target="#cut-detail-m-{{ $cut->id }}" aria-expanded="false" aria-controls="cut-detail-m-{{ $cut->id }}">
                        <i data-lucide="chevron-down" class="fs-16 me-1"></i>Diferencia por cuenta
                    </button>
                    <div class="collapse mt-2" id="cut-detail-m-{{ $cut->id }}">
                        <dl class="cut-amounts" hidden>
                            <div><dt>Saldo proyectado</dt><dd>{{ $money($cut->expected_leftover) }}</dd></div>
                            <div><dt>Tarjetas</dt><dd>{{ $money($cut->cards_amount) }}</dd></div>
                            <div><dt>Efectivo</dt><dd>{{ $money($cut->cash_amount) }}</dd></div>
                        </dl>
                        @if (empty($detail['rows']))
                            <p class="text-muted mb-0 small">Este corte no tiene saldos por cuenta.</p>
                        @else
                            @foreach ($detail['rows'] as $row)
                                @php($diff = (float) $row['difference'])
                                @php($cuadra = abs($diff) <= 0.01)
                                <div class="d-flex justify-content-between align-items-center small py-1 border-top cut-detail-account">
                                    <span>
                                        <span class="rounded-circle d-inline-block me-1" style="width: 10px; height: 10px; background: {{ preg_match('/^#[0-9a-f]{6}$/i', $row['color'] ?? '') ? $row['color'] : '#4d5761' }}"></span>
                                        {{ $row['name'] }}
                                        @unless ($row['has_baseline']) <small class="text-muted d-block">Desde el saldo inicial</small> @endunless
                                        <span class="text-muted d-block">Declarado {{ $money($row['real']) }} · Esperado {{ $money($row['expected']) }}</span>
                                    </span>
                                    <span class="fw-semibold {{ $cuadra ? 'text-success' : ($diff < 0 ? 'text-danger' : 'text-warning') }}">
                                        {{ $cuadra ? 'Cuadra' : (($diff < 0 ? 'Falta ' : 'Sobra ') . $money(abs($diff))) }}
                                    </span>
                                </div>
                            @endforeach
                        @endif
                    </div>
                </div>
            @empty
                <p class="text-center text-muted py-4 mb-0">Sin cortes</p>
            @endforelse
        </div>
    </div>
</section>
</div>
@endsection

@section('scripts')
<script>
    // La tabla y la lista móvil tienen controles distintos para el mismo corte.
    function revealPendingCut() {
        const match = /^#cut-(\d+)$/.exec(location.hash);
        if (!match) return;
        const controls = document.querySelectorAll('.cut-history .cut-toggle');
        const button = [...controls].find(control =>
            ['cut-detail-' + match[1], 'cut-detail-m-' + match[1]].includes(control.getAttribute('aria-controls'))
            && control.getClientRects().length
        );
        if (!button) return;
        if (button.getAttribute('aria-expanded') !== 'true') button.click();
        button.focus({ preventScroll: true });
        button.scrollIntoView({ block: 'center' });
    }
    document.addEventListener('DOMContentLoaded', revealPendingCut);
    window.addEventListener('hashchange', revealPendingCut);
</script>
@endsection
