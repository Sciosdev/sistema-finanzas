{{-- Los tres importes corresponden a periodos distintos. Se toman de Finanzas. --}}
@php
    $cut = $summary['latest_cut'];
    $nextDue = $summary['next_payments']->first(fn ($payment) => $payment['is_pending'] && ! $payment['is_overdue'] && $payment['due_date']);
    $monthLabel = \Illuminate\Support\Str::ucfirst($summary['period_label']);
@endphp
<div class="summary-snapshot" hidden>
    <section class="summary-today" aria-labelledby="moneyToday">
        <svg class="balance-orbit" viewBox="0 0 250 205" aria-hidden="true">
            <defs>
                <pattern id="balance-dot" width="5" height="5" patternUnits="userSpaceOnUse">
                    <circle cx="2" cy="2" r="1.15" fill="white"/>
                </pattern>
                <radialGradient id="balance-light" cx=".67" cy=".21" r=".79">
                    <stop stop-color="white" stop-opacity=".86"/>
                    <stop offset="1" stop-color="white" stop-opacity=".03"/>
                </radialGradient>
                <mask id="balance-shade"><circle cx="159" cy="97" r="76" fill="url(#balance-light)"/></mask>
            </defs>
            <g transform="rotate(-31 159 97)">
                <circle cx="159" cy="97" r="76" fill="url(#balance-dot)" mask="url(#balance-shade)"/>
                <g fill="none" stroke="white">
                    <circle cx="159" cy="97" r="92" opacity=".22" stroke-dasharray="2 5"/>
                    <ellipse cx="159" cy="97" rx="123" ry="35" opacity=".55"/>
                    <path d="M36 97a123 35 0 0 0 246 0" stroke-width="1.4"/>
                </g>
                <circle cx="216" cy="128" r="6" fill="var(--ob-accent)"/>
            </g>
        </svg>
        <div class="summary-value">
            <h2 id="moneyToday"><span class="balance-beacon"></span>Disponible hoy</h2>
            <time datetime="{{ today()->toDateString() }}">{{ today()->translatedFormat('j M Y') }}</time>
            <strong>{{ $money($availableTotal) }}</strong>
        </div>
        <dl class="summary-split">
            <div>
                <dt><i data-lucide="banknote"></i>Efectivo</dt>
                <dd>{{ $money($availableCash) }}</dd>
            </div>
            <div>
                <dt><i data-lucide="credit-card"></i>Tarjeta</dt>
                <dd>{{ $money($availableCards) }}</dd>
            </div>
        </dl>
    </section>

    <section class="card summary-month">
        <h2>Resultado del mes</h2>
        <span>{{ $monthLabel }}</span>
        <a href="{{ $dashboardDetailUrl('expected-leftover') }}" aria-label="Detalle del resultado del mes, {{ $money($heroLeftover) }}">
            <strong>{{ $money($heroLeftover) }}</strong><i data-lucide="arrow-up-right"></i>
        </a>
        <dl>
            <div><dt><i data-lucide="arrow-down-left"></i>Ingresos</dt><dd>{{ $money($heroIncome) }}</dd></div>
            <div><dt><i data-lucide="arrow-up-right"></i>Egresos</dt><dd>{{ $money($summary['expenses']) }}</dd></div>
        </dl>
    </section>

    <section class="card summary-cut">
        <h2>Último corte</h2>
        @if ($cut)
            <span>{{ $cut->cut_date->translatedFormat('j M Y') }}</span>
            <a href="{{ $dashboardDetailUrl('real-total-cut') }}" aria-label="Detalle del último corte, {{ $money($summary['real_total']) }}">
                <strong>{{ $money($summary['real_total']) }}</strong><i data-lucide="arrow-up-right"></i>
            </a>
            <a class="cut-status {{ $isBalanced ? 'is-balanced' : '' }}" href="{{ $dashboardDetailUrl('cut-difference') }}">
                <i data-lucide="{{ $isBalanced ? 'check' : 'triangle-alert' }}"></i>
                {{ $isBalanced ? 'Cuadra' : 'Revisar diferencia' }} · {{ $money($difference) }}
            </a>
        @else
            <span>{{ $monthLabel }}</span>
            <strong>Sin corte</strong>
            <a class="cut-status" href="{{ route('finance.cuts.index', ['month' => $summary['month_value']]) }}">Ver cortes <i data-lucide="arrow-up-right"></i></a>
        @endif
    </section>
</div>

<div class="summary-due" hidden>
    <i data-lucide="calendar-days"></i>
    <span>Próximo pago</span>
    @if ($nextDue)
        <strong>{{ $money($nextDue['amount_due']) }}</strong>
        <span>{{ $nextDue['name'] }} · {{ $nextDue['due_date']->translatedFormat('j M Y') }}</span>
    @else
        <span>Sin próximos vencimientos en {{ $summary['period_label'] }}</span>
    @endif
    <a href="{{ route('finance.planned.index', ['month' => $summary['month_value']]) }}">Ver flujo <i data-lucide="arrow-up-right"></i></a>
</div>
