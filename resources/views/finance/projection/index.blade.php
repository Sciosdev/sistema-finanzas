@extends('layouts.vertical', ['title' => 'Planificador'])

@section('content')
@php
    $money = fn ($value) => '$' . number_format((float) $value, 2);
    $riskBadges = [
        'ok' => ['class' => 'badge-soft-success', 'label' => 'OK'],
        'medium' => ['class' => 'badge-soft-warning', 'label' => 'Medio'],
        'high' => ['class' => 'badge-soft-danger', 'label' => 'Alto'],
        'critical' => ['class' => 'bg-danger', 'label' => 'Crítico'],
    ];
    $limitBadges = [
        'ok' => ['class' => 'badge-soft-success', 'label' => 'OK'],
        'warning' => ['class' => 'badge-soft-warning', 'label' => 'Advertencia'],
        'exceeded' => ['class' => 'badge-soft-danger', 'label' => 'Excedido'],
        'blocked' => ['class' => 'bg-danger', 'label' => 'Bloqueado'],
    ];
    $periodLabels = [
        'daily' => 'Diario',
        'weekly' => 'Semanal',
        'monthly' => 'Mensual',
    ];
    $meta = $projection['meta'];
    $summary = $projection['summary'];
    $warnings = $projection['warnings'];
    $recommendation = $paymentRecommendations ?? [
        'available' => ['safe_today' => 0, 'projected_today' => 0],
        'shortfall' => [
            'cash_needed_to_avoid_negative' => 0,
            'cash_needed_for_buffer' => 0,
            'first_risky_date' => null,
            'first_high_date' => null,
            'first_critical_date' => null,
            'min_safe_date' => null,
            'min_projected_date' => null,
        ],
        'recommendations' => [
            'pay_now' => [],
            'upcoming' => [],
            'wait_for_income' => [],
            'risky_payments' => [],
            'overdue_income_to_collect' => [],
        ],
        'messages' => [],
    ];
    $available = $recommendation['available'];
    $shortfall = $recommendation['shortfall'];
    $groups = $recommendation['recommendations'];
    $spendingLimitReport = $spendingLimits ?? [
        'available_safe_today' => 0,
        'limits' => [],
        'summary' => [
            'total_limits' => 0,
            'ok_count' => 0,
            'warning_count' => 0,
            'exceeded_count' => 0,
            'blocked_count' => 0,
        ],
        'messages' => [],
    ];
    $spendingLimitSummary = $spendingLimitReport['summary'];
    $spendingLimitRows = $spendingLimitReport['limits'];
    $expenseCategories = $expenseCategories ?? collect();
    $survivalBudget = $survivalBudget ?? [
        'window' => [
            'start_date' => $meta['start_date'],
            'end_date' => $meta['start_date'],
            'days_count' => 1,
            'next_income_date' => null,
            'next_income_name' => null,
            'next_income_amount' => 0,
            'window_reason' => 'Sin presupuesto calculado.',
            'has_next_income' => false,
        ],
        'money' => [
            'starting_balance' => 0,
            'obligations_total' => 0,
            'overdue_obligations_total' => 0,
            'upcoming_obligations_total' => 0,
            'buffer' => 0,
            'raw_survival_pool' => 0,
            'survival_pool' => 0,
            'shortfall_for_survival' => 0,
            'daily_total_allowance' => 0,
        ],
        'categories' => [],
        'summary' => [
            'total_categories' => 0,
            'total_assigned' => 0,
            'unassigned_amount' => 0,
            'has_historical_basis' => false,
        ],
        'alerts' => [
            'missing_next_income' => true,
            'insufficient_history' => true,
            'obligations_exceed_balance' => false,
            'buffer_at_risk' => false,
        ],
        'messages' => [],
    ];
    $survivalWindow = $survivalBudget['window'];
    $survivalMoney = $survivalBudget['money'];
    $survivalRows = $survivalBudget['categories'];
    $survivalAlerts = $survivalBudget['alerts'];
    $decisionPlan = $decisionPlan ?? [
        'headline' => ['message' => 'Plan recomendado no calculado.', 'status' => 'warning'],
        'buffer' => [
            'manual_buffer_reference' => null,
            'recommended_min_buffer' => 0,
            'recommended_ideal_buffer' => 0,
            'buffer_used' => 0,
            'buffer_reason' => 'Sin calculo disponible.',
        ],
        'current_window' => [
            'start_date' => $meta['start_date'],
            'end_date' => $meta['start_date'],
            'days_count' => 1,
            'next_income_date' => null,
            'next_income_name' => null,
            'next_income_amount' => 0,
        ],
        'money_plan' => [
            'starting_balance' => 0,
            'urgent_payments_reserve' => 0,
            'before_income_payments_reserve' => 0,
            'future_payments_reserve' => 0,
            'credit_reserve' => 0,
            'buffer_reserve' => 0,
            'living_money' => 0,
            'daily_living_allowance' => 0,
            'savings_possible' => 0,
            'shortfall' => 0,
        ],
        'savings_guidance' => [
            'recommended_normal_buffer' => 0,
            'recommended_ideal_buffer' => 0,
            'buffer_used' => 0,
            'current_buffer_gap' => 0,
            'ideal_buffer_gap' => 0,
            'free_savings_available' => 0,
            'should_save' => false,
            'message' => '',
        ],
        'actions' => [
            'pay_today' => [],
            'pay_before_income' => [],
            'reserve' => [],
            'wait' => [],
            'after_next_income' => [],
            'need_money' => [],
            'save' => [],
        ],
        'category_budget' => [],
        'credit_payoff_strategy' => [],
        'timeline_messages' => [],
        'warnings' => [],
    ];
    $decisionHeadline = $decisionPlan['headline'];
    $decisionBuffer = $decisionPlan['buffer'];
    $decisionWindow = $decisionPlan['current_window'];
    $decisionMoney = $decisionPlan['money_plan'];
    $decisionSavingsGuidance = $decisionPlan['savings_guidance'] ?? [
        'recommended_normal_buffer' => $decisionBuffer['recommended_min_buffer'] ?? 0,
        'recommended_ideal_buffer' => $decisionBuffer['recommended_ideal_buffer'] ?? 0,
        'buffer_used' => $decisionBuffer['buffer_used'] ?? 0,
        'current_buffer_gap' => 0,
        'ideal_buffer_gap' => 0,
        'free_savings_available' => $decisionMoney['savings_possible'] ?? 0,
        'should_save' => (float) ($decisionMoney['savings_possible'] ?? 0) > 0,
        'message' => '',
    ];
    $decisionActions = $decisionPlan['actions'];
    $decisionCategoryBudget = $decisionPlan['category_budget'];
    $decisionMessages = $decisionPlan['timeline_messages'];
    $decisionCreditPayoff = $decisionPlan['credit_payoff_strategy'] ?? [
        'mode' => 'period_credit_strategy',
        'current_period_credit_due' => 0,
        'horizon_credit_due' => 0,
        'future_credit_balance_reference' => 0,
        'total_pending_reference' => 0,
        'available_for_credit_payoff_now' => 0,
        'recommended_to_pay_now' => 0,
        'optional_extra_payment' => 0,
        'account_groups' => [],
        'recommended_actions' => [],
        'defer_actions' => [],
        'minimum_payment_actions' => [],
        'message' => 'Estrategia no calculada.',
        'after_next_income_message' => null,
    ];
    $decisionWarningLabels = [
        'no_next_income_within_horizon' => 'No hay ingreso esperado dentro del horizonte. El plan usa una ventana corta para no sobreestimar tu dinero.',
    ];
    $decisionWarnings = collect($decisionPlan['warnings'] ?? [])
        ->map(fn ($warning) => $decisionWarningLabels[$warning] ?? 'El plan detecto una advertencia que conviene revisar antes de decidir.')
        ->values()
        ->all();
    $decisionPayTodayKeys = collect($decisionActions['pay_today'] ?? [])
        ->map(fn ($item) => ($item['type'] ?? '') . ':' . ($item['id'] ?? '') . ':' . ($item['date'] ?? ''))
        ->all();
    $decisionDisplayActions = $decisionActions;
    $decisionDisplayActions['reserve'] = collect($decisionActions['reserve'] ?? [])
        ->reject(fn ($item) => in_array(($item['type'] ?? '') . ':' . ($item['id'] ?? '') . ':' . ($item['date'] ?? ''), $decisionPayTodayKeys, true))
        ->values()
        ->all();
    $decisionReserveHiddenCount = count($decisionActions['reserve'] ?? []) - count($decisionDisplayActions['reserve'] ?? []);
    $decisionActionTitles = [
        'pay_today' => 'Paga hoy',
        'pay_before_income' => 'Paga antes del ingreso',
        'reserve' => 'Reserva',
        'wait' => 'Espera',
        'after_next_income' => 'Despues del proximo ingreso',
        'need_money' => 'Necesitas conseguir',
        'save' => ($decisionSavingsGuidance['should_save'] ?? false) ? 'Ahorro libre' : 'Ahorro sugerido',
    ];
    $decisionHeadlineClass = match ($decisionHeadline['status'] ?? 'warning') {
        'ok' => 'alert-success',
        'critical' => 'alert-danger',
        default => 'alert-warning',
    };
    $creditSimulationInput = $creditSimulationInput ?? ['amount' => 0, 'horizon_days' => $horizon, 'strategy' => 'balanced'];
    $creditSimulation = $creditSimulation ?? null;
    $creditOptions = $creditOptions ?? collect();
    $creditAccounts = $creditAccounts ?? collect();
    $creditCostLabels = [
        'total_percent' => 'Porcentaje total',
        'fixed_fee' => 'Comisión fija',
        'percent_plus_fee' => 'Porcentaje + comisión',
    ];
    $creditStrategyLabels = [
        'balanced' => 'Balanceado',
        'cheapest' => 'Menor costo',
        'lowest_monthly' => 'Menor mensualidad',
        'safest_flow' => 'Flujo más seguro',
    ];
@endphp

@include('finance.partials.flash')

<div class="finance-planner" data-planner data-plan-initial="{{ $creditSimulation ? 'simular' : 'periodos' }}"
    @if ($errors->any() || session('success') || session('error')) data-plan-response @endif>
<div class="row plan-heading align-items-center mb-3">
    <div class="col-md-6">
        <h1 class="h4 mb-0 fw-semibold">Planificador de flujo</h1>
        <p class="text-muted mb-0 small">Proyección diaria del {{ $meta['start_date'] }} al {{ $meta['end_date'] }} sobre la misma base conciliada que los cortes.</p>
    </div>
    <div class="col-md-6">
        <div class="plan-horizons d-flex justify-content-md-end gap-2 mt-2 mt-md-0">
            @foreach ($horizons as $option)
                <a href="{{ route('finance.projection.index', ['horizonte' => $option]) }}"
                   @if ($horizon === $option) aria-current="page" @endif class="btn {{ $horizon === $option ? 'btn-primary' : 'btn-outline-primary' }}">
                    {{ $option }} días
                </a>
            @endforeach
        </div>
    </div>
</div>

<dl class="plan-overview" hidden>
    <div>
        <dt>Saldo inicial</dt>
        <dd>{{ $money($meta['starting_balance']) }}</dd>
    </div>
    <div>
        <dt>Saldo seguro final</dt>
        <dd @class(['text-danger' => $summary['end_balance_safe'] < $meta['buffer']])>{{ $money($summary['end_balance_safe']) }}</dd>
    </div>
    <div>
        <dt>Saldo proyectado final</dt>
        <dd @class(['text-danger' => $summary['end_balance_projected'] < $meta['buffer']])>{{ $money($summary['end_balance_projected']) }}</dd>
    </div>
</dl>

<nav class="plan-nav" aria-label="Secciones del Planificador" hidden>
    @foreach ([
        'periodos' => ['calendar-range', 'Periodos'],
        'diario' => ['list-filter', 'Diario'],
        'limites' => ['gauge', 'Límites'],
        'simular' => ['calculator', 'Simular'],
        'opciones' => ['credit-card', 'Opciones'],
        'ajustes' => ['settings-2', 'Ajustes'],
    ] as $section => [$icon, $label])
        <a href="#plan-{{ $section }}" data-plan-link="{{ $section }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>
    @endforeach
</nav>

@if (in_array('no_baseline_cut', $warnings, true))
    <div class="alert alert-info d-flex align-items-center" role="alert">
        <i data-lucide="flag" class="me-2"></i>
        Aún no tienes cortes: el saldo inicial usa el saldo de apertura de tus cuentas más los movimientos capturados. Haz tu primer corte para anclar la proyección a dinero contado.
    </div>
@endif

@if (in_array('stale_baseline', $warnings, true))
    <div class="alert alert-warning d-flex align-items-center" role="alert">
        <i data-lucide="clock-alert" class="me-2"></i>
        Tu último corte es del {{ $meta['baseline_cut_date'] }} ({{ $meta['baseline_age_days'] }} días): la proyección sigue siendo válida, pero conviene hacer un corte nuevo.
    </div>
@endif

@if (in_array('next_month_flow_empty', $warnings, true))
    <div class="alert alert-warning d-flex align-items-center" role="alert">
        <i data-lucide="calendar-x" class="me-2"></i>
        El horizonte entra al mes siguiente y ese mes aún no tiene flujo planeado: los días de ese mes pueden verse más optimistas de lo real.
    </div>
@endif

<div id="plan-periodos" data-plan-section="periodos" tabindex="-1">
@include('finance.projection.partials.period-plan')

<div class="card border-info" id="plan-recomendado" tabindex="-1">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h4 class="card-title mb-0">Plan recomendado</h4>
            <p class="text-muted small mb-0">
                Ventana del {{ $decisionWindow['start_date'] }} al {{ $decisionWindow['end_date'] }}
                @if ($decisionWindow['next_income_date'])
                    - siguiente ingreso: {{ $decisionWindow['next_income_date'] }}
                    @if ($decisionWindow['next_income_name'])
                        ({{ $decisionWindow['next_income_name'] }} por {{ $money($decisionWindow['next_income_amount']) }})
                    @endif
                @else
                    - sin ingreso dentro del horizonte
                @endif
            </p>
        </div>
        <span class="badge badge-soft-info">{{ $decisionWindow['days_count'] }} dia(s)</span>
    </div>
    <div class="card-body">
        <div class="alert {{ $decisionHeadlineClass }} d-flex align-items-center" role="alert">
            <i data-lucide="{{ ($decisionHeadline['status'] ?? 'warning') === 'critical' ? 'triangle-alert' : 'wallet' }}" class="me-2"></i>
            {{ $decisionHeadline['message'] }}
        </div>

        @if (count($decisionMessages) > 0)
            <div class="row g-2 mb-3">
                @foreach ($decisionMessages as $message)
                    <div class="col-md-6 col-xl-4">
                        <div class="alert alert-light border mb-0 py-2 small">{{ $message }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="row g-2 mb-3">
            <div class="col-md-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Colchón recomendado normal</p>
                    <h5 class="mb-0">{{ $money($decisionBuffer['recommended_min_buffer']) }}</h5>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Colchón ideal</p>
                    <h5 class="mb-0">{{ $money($decisionBuffer['recommended_ideal_buffer']) }}</h5>
                    <p class="small text-muted mb-0">Meta más cómoda, no obligatoria.</p>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Colchón protegido en este plan</p>
                    <h5 class="mb-0">{{ $money($decisionBuffer['buffer_used']) }}</h5>
                </div>
            </div>
            <div class="col-md-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Colchón manual anterior / referencia</p>
                    <h5 class="mb-0">
                        @if ($decisionBuffer['manual_buffer_reference'] !== null)
                            {{ $money($decisionBuffer['manual_buffer_reference']) }}
                        @else
                            Sin capturar
                        @endif
                    </h5>
                </div>
            </div>
        </div>

        <div class="alert alert-light border py-2 small mb-3">
            {{ $decisionBuffer['buffer_reason'] }}
        </div>

        <div class="alert alert-light border py-2 small mb-3">
            <div class="fw-semibold mb-1">Prioridad del dinero:</div>
            <ol class="mb-0 ps-3">
                <li>Pagos urgentes</li>
                <li>Cobros automáticos</li>
                <li>Créditos mínimos</li>
                <li>Comida, gasolina y gastos básicos</li>
                <li>Colchón recomendado</li>
                <li>Colchón ideal</li>
                <li>Ahorro libre</li>
            </ol>
        </div>

        <div class="row g-2 mb-3">
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Pagos urgentes</p>
                    <h5 class="mb-0 text-danger">{{ $money($decisionMoney['urgent_payments_reserve']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Pagos antes del ingreso</p>
                    <h5 class="mb-0 text-warning">{{ $money($decisionMoney['before_income_payments_reserve']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Pagos futuros</p>
                    <h5 class="mb-0">{{ $money($decisionMoney['future_payments_reserve']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Créditos</p>
                    <h5 class="mb-0">{{ $money($decisionMoney['credit_reserve']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Colchón</p>
                    <h5 class="mb-0">{{ $money($decisionMoney['buffer_reserve']) }}</h5>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Dinero para vivir</p>
                    <h5 class="mb-0 {{ $decisionMoney['living_money'] > 0 ? 'text-success' : 'text-danger' }}">{{ $money($decisionMoney['living_money']) }}</h5>
                    <p class="small text-muted mb-0">{{ $money($decisionMoney['daily_living_allowance']) }} diarios</p>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">{{ ($decisionSavingsGuidance['should_save'] ?? false) ? 'Ahorro libre' : 'Ahorro sugerido' }}</p>
                    <h5 class="mb-0 text-success">{{ $money($decisionSavingsGuidance['free_savings_available'] ?? 0) }}</h5>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Faltante</p>
                    <h5 class="mb-0 {{ $decisionMoney['shortfall'] > 0 ? 'text-danger' : 'text-success' }}">{{ $money($decisionMoney['shortfall']) }}</h5>
                </div>
            </div>
        </div>

        @if (($decisionSavingsGuidance['message'] ?? '') !== '')
            <div class="alert alert-light border py-2 small mb-3">
                {{ $decisionSavingsGuidance['message'] }}
            </div>
        @endif

        <div class="border rounded p-3 mb-3">
            <div class="d-flex flex-column flex-lg-row justify-content-between gap-2 mb-3">
                <div>
                    <h5 class="mb-1">Estrategia de créditos del periodo</h5>
                    <div class="text-muted small">{{ $decisionCreditPayoff['message'] }}</div>
                    @if ($decisionCreditPayoff['after_next_income_message'] ?? null)
                        <div class="text-muted small">{{ $decisionCreditPayoff['after_next_income_message'] }}</div>
                    @endif
                </div>
                <span class="badge badge-soft-info align-self-lg-start">Modo: {{ $decisionCreditPayoff['mode'] ?? 'period_credit_strategy' }}</span>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-md-6 col-xl-3">
                    <div class="border rounded p-2 h-100">
                        <p class="text-muted small mb-1">Monto a cubrir en el horizonte</p>
                        <h5 class="mb-0 text-primary">{{ $money($decisionCreditPayoff['horizon_credit_due'] ?? 0) }}</h5>
                        <div class="text-muted small">Este mes: {{ $money($decisionCreditPayoff['current_period_credit_due'] ?? 0) }}</div>
                    </div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <div class="border rounded p-2 h-100">
                        <p class="text-muted small mb-1">Deuda futura como referencia</p>
                        <h5 class="mb-0">{{ $money($decisionCreditPayoff['future_credit_balance_reference'] ?? 0) }}</h5>
                        <div class="text-muted small">No es obligación inmediata.</div>
                    </div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <div class="border rounded p-2 h-100">
                        <p class="text-muted small mb-1">Recomendado pagar hoy</p>
                        <h5 class="mb-0 text-primary">{{ $money($decisionCreditPayoff['recommended_to_pay_now'] ?? 0) }}</h5>
                        <div class="text-muted small">Disponible: {{ $money($decisionCreditPayoff['available_for_credit_payoff_now'] ?? 0) }}</div>
                    </div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <div class="border rounded p-2 h-100">
                        <p class="text-muted small mb-1">Abono extra opcional</p>
                        <h5 class="mb-0">{{ $money($decisionCreditPayoff['optional_extra_payment'] ?? 0) }}</h5>
                        <div class="text-muted small">Solo si sobra dinero.</div>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-4">
                    <h6 class="mb-2">Cuentas a cubrir en este periodo</h6>
                    @forelse ($decisionCreditPayoff['recommended_actions'] ?? [] as $action)
                        @php $isOptional = ($action['action'] ?? '') === 'optional_extra_payment_account'; @endphp
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div>
                                <div class="fw-semibold">Cuenta: {{ $action['account_name'] ?: 'Sin cuenta' }}</div>
                                <div class="text-muted small">{{ $isOptional ? 'Abono extra opcional' : 'Cubrir periodo' }}: {{ $money($action['amount']) }}</div>
                                <div class="text-muted small">Monto a cubrir en el horizonte: {{ $money($action['horizon_balance'] ?? 0) }}</div>
                                @if ($action['next_due_date'] ?? null)
                                    <div class="text-muted small">Próximo vencimiento: {{ $action['next_due_date'] }}</div>
                                @endif
                                @if (($action['future_balance_reference'] ?? 0) > 0)
                                    <div class="text-muted small">Deuda futura como referencia: {{ $money($action['future_balance_reference']) }}</div>
                                @endif
                                <div class="d-flex flex-wrap gap-1 my-1">
                                    <span class="badge {{ $isOptional ? 'badge-soft-info' : 'badge-soft-success' }}">
                                        {{ $isOptional ? 'Abono extra opcional' : 'Cubrir periodo' }}
                                    </span>
                                    <span class="badge badge-soft-warning">{{ $action['pressure_label'] ?? 'Deuda pendiente' }}</span>
                                </div>
                                @if (! empty($action['items_in_horizon']))
                                    <div class="text-muted small">Mensualidades incluidas en este periodo:</div>
                                    <ul class="small text-muted mb-1 ps-3">
                                        @foreach ($action['items_in_horizon'] as $item)
                                            <li>{{ $item['credit_name'] }} {{ $money($item['amount'] ?? 0) }} @if ($item['due_date'] ?? null)<span class="text-muted">({{ $item['due_date'] }})</span>@endif</li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if (! empty($action['future_items_reference']))
                                    <details class="small mb-1">
                                        <summary class="text-muted">Deuda futura como referencia ({{ count($action['future_items_reference']) }})</summary>
                                        <ul class="small text-muted mb-1 ps-3">
                                            @foreach ($action['future_items_reference'] as $item)
                                                <li>{{ $item['credit_name'] }} {{ $money($item['amount'] ?? 0) }} @if ($item['due_date'] ?? null)<span class="text-muted">({{ $item['due_date'] }})</span>@endif</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                                <div class="text-muted small">Motivo: {{ $action['explanation'] ?? $action['reason'] }}</div>
                            </div>
                            <div class="fw-semibold text-end">{{ $money($action['amount']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Sin mensualidades del periodo por cubrir por ahora.</p>
                    @endforelse
                </div>
                <div class="col-lg-4">
                    <h6 class="mb-2">Deuda futura / después del horizonte</h6>
                    @forelse ($decisionCreditPayoff['defer_actions'] ?? [] as $action)
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div>
                                <div class="fw-semibold">Cuenta: {{ $action['account_name'] ?: 'Sin cuenta' }}</div>
                                <div class="text-muted small">Deuda futura como referencia: {{ $money($action['future_balance_reference'] ?? 0) }}</div>
                                @if ($action['next_due_date'] ?? null)
                                    <div class="text-muted small">Próximo vencimiento: {{ $action['next_due_date'] }}</div>
                                @endif
                                <div class="d-flex flex-wrap gap-1 my-1">
                                    <span class="badge badge-soft-secondary">Referencia</span>
                                    <span class="badge badge-soft-warning">{{ $action['pressure_label'] ?? 'Deuda futura' }}</span>
                                </div>
                                <div class="text-muted small">{{ $action['suggested_moment'] }}</div>
                                @if (! empty($action['future_items_reference']))
                                    <div class="text-muted small">Mensualidades futuras:</div>
                                    <ul class="small text-muted mb-1 ps-3">
                                        @foreach ($action['future_items_reference'] as $item)
                                            <li>{{ $item['credit_name'] }} {{ $money($item['amount'] ?? 0) }} @if ($item['due_date'] ?? null)<span class="text-muted">({{ $item['due_date'] }})</span>@endif</li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="text-muted small">Motivo: {{ $action['explanation'] ?? $action['reason'] }}</div>
                            </div>
                            <div class="fw-semibold text-end">{{ $money($action['future_balance_reference'] ?? 0) }}</div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">No hay deuda futura fuera del horizonte.</p>
                    @endforelse
                </div>
                <div class="col-lg-4">
                    <h6 class="mb-2">Mensualidad mínima</h6>
                    @forelse ($decisionCreditPayoff['minimum_payment_actions'] ?? [] as $action)
                        <div class="d-flex justify-content-between gap-2 mb-2">
                            <div>
                                <div class="fw-semibold">Cuenta: {{ $action['account_name'] ?: 'Sin cuenta' }}</div>
                                <div class="text-muted small">Mínimo antes del ingreso: {{ $money($action['amount'] ?? 0) }}</div>
                                @if ($action['next_due_date'] ?? null)
                                    <div class="text-muted small">Próximo vencimiento: {{ $action['next_due_date'] }}</div>
                                @endif
                                <div class="d-flex flex-wrap gap-1 my-1">
                                    <span class="badge badge-soft-info">Mensualidad mínima</span>
                                    <span class="badge badge-soft-warning">{{ $action['pressure_label'] ?? 'Deuda pendiente' }}</span>
                                </div>
                                @if (! empty($action['items_in_horizon']))
                                    <div class="text-muted small">Créditos/mensualidades incluidas:</div>
                                    <ul class="small text-muted mb-1 ps-3">
                                        @foreach ($action['items_in_horizon'] as $item)
                                            <li>{{ $item['credit_name'] }} {{ $money($item['amount'] ?? 0) }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                                <div class="text-muted small">Motivo: {{ $action['explanation'] ?? $action['reason'] }}</div>
                            </div>
                            <div class="fw-semibold text-end">{{ $money($action['amount']) }}</div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Sin mensualidades mínimas antes del siguiente ingreso.</p>
                    @endforelse
                </div>
            </div>

            <div class="alert alert-light border py-2 small mb-0 mt-3">
                Esto es solo una recomendación. No se creó ningún movimiento ni se marcó ningún crédito como pagado.
                La deuda futura se muestra como referencia; no recomendamos cubrir hoy mensualidades de meses futuros.
            </div>
        </div>

        <div class="row g-2 mb-3">
            @foreach ($decisionActionTitles as $actionKey => $title)
                <div class="col-md-6 col-xl-4">
                    <div class="border rounded p-2 h-100">
                        <h6 class="mb-2">{{ $title }}</h6>
                        @if ($actionKey === 'reserve' && $decisionReserveHiddenCount > 0)
                            <div class="badge badge-soft-info mb-2">Ya incluido en Paga hoy</div>
                        @endif
                        @forelse ($decisionDisplayActions[$actionKey] ?? [] as $item)
                            @php
                                $automaticChargeState = $item['automatic_charge_state'] ?? null;
                                $automaticChargeStateLabel = match ($automaticChargeState) {
                                    'before' => 'Reserva este dinero; no es pago manual anticipado.',
                                    'in_window' => 'En ventana de cobro',
                                    'after' => 'Ventana vencida',
                                    default => null,
                                };
                                $automaticChargeStateClass = match ($automaticChargeState) {
                                    'in_window' => 'badge-soft-warning',
                                    'after' => 'badge-soft-danger',
                                    default => 'badge-soft-info',
                                };
                            @endphp
                            <div class="d-flex justify-content-between gap-2 mb-2">
                                <div>
                                    <div class="fw-semibold">{{ $item['name'] }}</div>
                                    @if ($item['is_automatic_charge'] ?? false)
                                        <div class="d-flex flex-wrap gap-1 my-1">
                                            <span class="badge badge-soft-info">Cobro automático</span>
                                            @if ($automaticChargeStateLabel)
                                                <span class="badge {{ $automaticChargeStateClass }}">{{ $automaticChargeStateLabel }}</span>
                                            @endif
                                        </div>
                                    @endif
                                    @if (($item['is_forced_charge_window'] ?? false) && ($item['charge_window_start'] ?? null) && ($item['charge_window_end'] ?? null))
                                        <div class="text-muted small">Ventana de cobro: {{ $item['charge_window_start'] }} a {{ $item['charge_window_end'] }}</div>
                                    @endif
                                    <div class="text-muted small">{{ $item['reason'] }}</div>
                                    @if ($item['date'])
                                        <div class="text-muted small">{{ $item['date'] }}</div>
                                    @endif
                                </div>
                                <div class="text-end fw-semibold">{{ $money($item['amount']) }}</div>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">
                                @if ($actionKey === 'reserve' && $decisionReserveHiddenCount > 0)
                                    Sin reservas futuras adicionales.
                                @else
                                    Sin acciones en esta bolsa.
                                @endif
                            </p>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>

        <div class="table-responsive mb-3">
            <table data-plan-width="normal" class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Presupuesto por categoría</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Diario</th>
                        <th class="text-end">Hoy</th>
                        <th>Mensaje</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($decisionCategoryBudget as $row)
                        <tr>
                            <td data-plan-column="Presupuesto por categoría" class="fw-semibold">{{ $row['category_name'] }}</td>
                            <td data-plan-column="Total" class="text-end">{{ $money($row['budget_total']) }}</td>
                            <td data-plan-column="Diario" class="text-end">{{ $money($row['daily_allowance']) }}</td>
                            <td data-plan-column="Hoy" class="text-end">{{ $money($row['recommended_today']) }}</td>
                            <td data-plan-column="Mensaje" class="small text-muted">{{ $row['message'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">No hay presupuesto por categoría disponible.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if (count($decisionWarnings) > 0)
            <div class="row g-2">
                @foreach ($decisionWarnings as $warning)
                    <div class="col-md-6 col-xl-4">
                        <div class="alert alert-warning mb-0 py-2 small">{{ $warning }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="row plan-baseline">
    <div class="col-6 col-lg-2">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1 small">Saldo inicial (hoy)</p>
                <h5 class="mb-0">{{ $money($meta['starting_balance']) }}</h5>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1 small">Colchón manual anterior / referencia</p>
                <h5 class="mb-0">{{ $money($meta['buffer']) }}</h5>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1 small">Saldo seguro final</p>
                <h5 class="mb-0 {{ $summary['end_balance_safe'] < $meta['buffer'] ? 'text-danger' : 'text-success' }}">{{ $money($summary['end_balance_safe']) }}</h5>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1 small">Saldo proyectado final</p>
                <h5 class="mb-0 {{ $summary['end_balance_projected'] < $meta['buffer'] ? 'text-danger' : 'text-success' }}">{{ $money($summary['end_balance_projected']) }}</h5>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1 small">Primer día con riesgo</p>
                <h5 class="mb-0">{{ $summary['first_risky_date'] ?? 'Sin riesgo' }}</h5>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="card">
            <div class="card-body">
                <p class="text-muted mb-1 small">Peor riesgo</p>
                <h5 class="mb-0">
                    <span class="badge {{ $riskBadges[$summary['max_risk']]['class'] }}">{{ $riskBadges[$summary['max_risk']]['label'] }}</span>
                </h5>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-6 col-lg-3">
        <div class="card border-success">
            <div class="card-body">
                <p class="text-muted mb-1 small">Disponible seguro hoy</p>
                <h4 class="mb-0 text-success">{{ $money($available['safe_today']) }}</h4>
                <p class="text-muted small mb-0">Sin confiar en ingresos futuros.</p>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card border-info">
            <div class="card-body">
                <p class="text-muted mb-1 small">Disponible proyectado hoy</p>
                <h4 class="mb-0 text-info">{{ $money($available['projected_today']) }}</h4>
                <p class="text-muted small mb-0">Incluye ingresos esperados.</p>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card {{ $shortfall['cash_needed_to_avoid_negative'] > 0 ? 'border-danger' : 'border-success' }}">
            <div class="card-body">
                <p class="text-muted mb-1 small">Faltante para no quedar negativo</p>
                <h4 class="mb-0 {{ $shortfall['cash_needed_to_avoid_negative'] > 0 ? 'text-danger' : 'text-success' }}">{{ $money($shortfall['cash_needed_to_avoid_negative']) }}</h4>
                <p class="text-muted small mb-0">Según el mínimo proyectado.</p>
            </div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="card {{ $shortfall['cash_needed_for_buffer'] > 0 ? 'border-warning' : 'border-success' }}">
            <div class="card-body">
                <p class="text-muted mb-1 small">Faltante para mantener colchón</p>
                <h4 class="mb-0 {{ $shortfall['cash_needed_for_buffer'] > 0 ? 'text-warning' : 'text-success' }}">{{ $money($shortfall['cash_needed_for_buffer']) }}</h4>
                <p class="text-muted small mb-0">Meta: {{ $money($meta['buffer']) }}.</p>
            </div>
        </div>
    </div>
</div>

<div class="d-flex align-items-center justify-content-between mb-2">
    <h5 class="mb-0 fw-semibold">Recomendaciones</h5>
    @if ($shortfall['first_high_date'] || $shortfall['first_critical_date'])
        <span class="badge badge-soft-danger">
            @if ($shortfall['first_critical_date'])
                Crítico: {{ $shortfall['first_critical_date'] }}
            @else
                Alto: {{ $shortfall['first_high_date'] }}
            @endif
        </span>
    @endif
</div>

@if (count($recommendation['messages']) > 0)
    <div class="row g-2 mb-3">
        @foreach ($recommendation['messages'] as $message)
            <div class="col-md-6 col-xl-4">
                <div class="alert alert-light border mb-0 py-2 small">{{ $message }}</div>
            </div>
        @endforeach
    </div>
@endif

<div class="row">
    <div class="col-lg-6 col-xl-4">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">Paga / atiende hoy</h4>
            </div>
            <div class="card-body">
                @forelse ($groups['pay_now'] as $item)
                    <div class="d-flex justify-content-between gap-3 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $item['name'] }}</div>
                            <div class="text-muted small">
                                {{ $item['reason'] }}
                                @if ($item['is_overdue'])<span class="badge badge-soft-danger ms-1">Vencido</span>@endif
                            </div>
                        </div>
                        <div class="text-end fw-semibold text-danger">−{{ $money($item['amount']) }}</div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">Sin pagos urgentes para hoy.</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-6 col-xl-4">
        <div class="card">
            <div class="card-header">
                <h4 class="card-title mb-0">Próximos pagos</h4>
            </div>
            <div class="card-body">
                @forelse ($groups['upcoming'] as $group)
                    <div class="mb-3">
                        <div class="fw-semibold small text-muted mb-1">{{ $group['date'] }}</div>
                        @foreach ($group['items'] as $item)
                            <div class="d-flex justify-content-between gap-3 mb-1">
                                <span>{{ $item['name'] }}</span>
                                <span class="text-danger">−{{ $money($item['amount']) }}</span>
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="text-muted small mb-0">Sin pagos próximos dentro del horizonte.</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-6 col-xl-4">
        <div class="card border-warning">
            <div class="card-header">
                <h4 class="card-title mb-0">Dependen de ingresos</h4>
            </div>
            <div class="card-body">
                @forelse ($groups['wait_for_income'] as $item)
                    <div class="d-flex justify-content-between gap-3 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $item['name'] }}</div>
                            <div class="text-muted small">{{ $item['date'] }}</div>
                        </div>
                        <div class="text-end text-warning fw-semibold">−{{ $money($item['amount']) }}</div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No hay pagos condicionados a ingresos esperados.</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-6 col-xl-4">
        <div class="card border-danger">
            <div class="card-header">
                <h4 class="card-title mb-0">Riesgosos</h4>
            </div>
            <div class="card-body">
                @forelse ($groups['risky_payments'] as $item)
                    <div class="d-flex justify-content-between gap-3 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $item['name'] }}</div>
                            <div class="text-muted small">
                                {{ $item['date'] }}
                                <span class="badge {{ $riskBadges[$item['risk_after_payment']]['class'] }} ms-1">{{ $riskBadges[$item['risk_after_payment']]['label'] }}</span>
                            </div>
                        </div>
                        <div class="text-end text-danger fw-semibold">−{{ $money($item['amount']) }}</div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No hay pagos riesgosos en este horizonte.</p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="col-lg-6 col-xl-4">
        <div class="card border-warning">
            <div class="card-header">
                <h4 class="card-title mb-0">Ingresos vencidos por cobrar</h4>
            </div>
            <div class="card-body">
                @forelse ($groups['overdue_income_to_collect'] as $item)
                    <div class="d-flex justify-content-between gap-3 mb-2">
                        <div>
                            <div class="fw-semibold">{{ $item['name'] }}</div>
                            <div class="text-muted small">@if ($item['due_date'])Vencía el {{ $item['due_date'] }}@else Sin fecha registrada @endif</div>
                        </div>
                        <div class="text-end text-success fw-semibold">+{{ $money($item['amount']) }}</div>
                    </div>
                @empty
                    <p class="text-muted small mb-0">No hay ingresos vencidos reportados.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>

<div class="card border-success">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h4 class="card-title mb-0">Presupuesto sugerido hasta tu proximo ingreso</h4>
            <p class="text-muted small mb-0">{{ $survivalWindow['window_reason'] }}</p>
        </div>
        <span class="badge {{ $survivalMoney['survival_pool'] > 0 ? 'badge-soft-success' : 'badge-soft-danger' }}">
            {{ $survivalWindow['days_count'] }} dia(s)
        </span>
    </div>
    <div class="card-body">
        <div class="alert {{ $survivalMoney['survival_pool'] > 0 ? 'alert-success' : 'alert-danger' }} d-flex align-items-center" role="alert">
            <i data-lucide="{{ $survivalMoney['survival_pool'] > 0 ? 'wallet' : 'triangle-alert' }}" class="me-2"></i>
            @if ($survivalMoney['survival_pool'] > 0)
                Puedes vivir con {{ $money($survivalMoney['daily_total_allowance']) }} diarios hasta tu proximo ingreso.
            @else
                No hay dinero libre para gastar sin romper pagos o colchon. Te faltan {{ $money($survivalMoney['shortfall_for_survival']) }}.
            @endif
        </div>

        <div class="row g-2 mb-3">
            <div class="col-6 col-xl-2">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Desde hoy</p>
                    <h6 class="mb-0">{{ $survivalWindow['start_date'] }}</h6>
                </div>
            </div>
            <div class="col-6 col-xl-2">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Siguiente ingreso</p>
                    <h6 class="mb-0">{{ $survivalWindow['next_income_date'] ?? 'No capturado' }}</h6>
                    @if ($survivalWindow['next_income_name'])
                        <p class="small text-muted mb-0">{{ $survivalWindow['next_income_name'] }} - {{ $money($survivalWindow['next_income_amount']) }}</p>
                    @endif
                </div>
            </div>
            <div class="col-6 col-xl-2">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Saldo actual</p>
                    <h6 class="mb-0">{{ $money($survivalMoney['starting_balance']) }}</h6>
                </div>
            </div>
            <div class="col-6 col-xl-2">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Pagos a cubrir</p>
                    <h6 class="mb-0 text-danger">{{ $money($survivalMoney['obligations_total']) }}</h6>
                </div>
            </div>
            <div class="col-6 col-xl-2">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Colchon</p>
                    <h6 class="mb-0">{{ $money($survivalMoney['buffer']) }}</h6>
                </div>
            </div>
            <div class="col-6 col-xl-2">
                <div class="border rounded p-2 h-100">
                    <p class="text-muted small mb-1">Para vivir</p>
                    <h6 class="mb-0 {{ $survivalMoney['raw_survival_pool'] < 0 ? 'text-danger' : 'text-success' }}">{{ $money($survivalMoney['raw_survival_pool']) }}</h6>
                </div>
            </div>
        </div>

        @if ($survivalAlerts['missing_next_income'] || $survivalAlerts['insufficient_history'] || $survivalAlerts['obligations_exceed_balance'] || $survivalAlerts['buffer_at_risk'])
            <div class="row g-2 mb-3">
                @if ($survivalAlerts['missing_next_income'])
                    <div class="col-md-6 col-xl-3"><div class="alert alert-warning mb-0 py-2 small">No hay siguiente ingreso capturado.</div></div>
                @endif
                @if ($survivalAlerts['insufficient_history'])
                    <div class="col-md-6 col-xl-3"><div class="alert alert-info mb-0 py-2 small">No hay historial suficiente; se uso distribucion base.</div></div>
                @endif
                @if ($survivalAlerts['obligations_exceed_balance'])
                    <div class="col-md-6 col-xl-3"><div class="alert alert-danger mb-0 py-2 small">Tus pagos superan tu saldo disponible.</div></div>
                @endif
                @if ($survivalAlerts['buffer_at_risk'])
                    <div class="col-md-6 col-xl-3"><div class="alert alert-danger mb-0 py-2 small">El colchon esta en riesgo.</div></div>
                @endif
            </div>
        @endif

        @if (count($survivalBudget['messages']) > 0)
            <div class="row g-2 mb-3">
                @foreach ($survivalBudget['messages'] as $message)
                    <div class="col-md-6 col-xl-4">
                        <div class="alert alert-light border mb-0 py-2 small">{{ $message }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="table-responsive">
            <table data-plan-width="normal" class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Categoria</th>
                        <th class="text-end">Presupuesto total</th>
                        <th class="text-end">Recomendado diario</th>
                        <th class="text-end">Gastado en ventana</th>
                        <th class="text-end">Restante</th>
                        <th class="text-end">Recomendado hoy</th>
                        <th>Mensaje</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($survivalRows as $row)
                        <tr>
                            <td data-plan-column="Categoria" class="fw-semibold">{{ $row['category_name'] }}</td>
                            <td data-plan-column="Presupuesto total" class="text-end">{{ $money($row['budget_total']) }}</td>
                            <td data-plan-column="Recomendado diario" class="text-end">{{ $money($row['daily_allowance']) }}</td>
                            <td data-plan-column="Gastado en ventana" class="text-end text-danger">{{ $money($row['already_spent_in_window']) }}</td>
                            <td data-plan-column="Restante" class="text-end {{ $row['remaining_for_category'] < 0 ? 'text-danger' : 'text-success' }}">{{ $money($row['remaining_for_category']) }}</td>
                            <td data-plan-column="Recomendado hoy" class="text-end fw-semibold">{{ $money($row['recommended_today']) }}</td>
                            <td data-plan-column="Mensaje" class="small text-muted">{{ $row['message'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-3">No hay presupuesto sugerido disponible.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>

<div class="card border-primary" id="plan-limites" data-plan-section="limites" tabindex="-1">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h4 class="card-title mb-0">Límites de gasto</h4>
            <p class="text-muted small mb-0">Control por categoría cruzado con tu disponible seguro de hoy.</p>
        </div>
        <span class="badge badge-soft-primary">Seguro hoy: {{ $money($spendingLimitReport['available_safe_today']) }}</span>
    </div>
    <div class="card-body">
        <div class="row g-2 mb-3">
            <div class="col-6 col-lg">
                <div class="border rounded p-2">
                    <p class="text-muted small mb-1">Configurados</p>
                    <h5 class="mb-0">{{ $spendingLimitSummary['total_limits'] }}</h5>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="border rounded p-2">
                    <p class="text-muted small mb-1">OK</p>
                    <h5 class="mb-0 text-success">{{ $spendingLimitSummary['ok_count'] }}</h5>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="border rounded p-2">
                    <p class="text-muted small mb-1">Advertencia</p>
                    <h5 class="mb-0 text-warning">{{ $spendingLimitSummary['warning_count'] }}</h5>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="border rounded p-2">
                    <p class="text-muted small mb-1">Excedidos</p>
                    <h5 class="mb-0 text-danger">{{ $spendingLimitSummary['exceeded_count'] }}</h5>
                </div>
            </div>
            <div class="col-6 col-lg">
                <div class="border rounded p-2">
                    <p class="text-muted small mb-1">Bloqueados</p>
                    <h5 class="mb-0 text-danger">{{ $spendingLimitSummary['blocked_count'] }}</h5>
                </div>
            </div>
        </div>

        <div class="table-responsive mb-3">
            <table data-plan-width="wide" class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Categoría</th>
                        <th>Periodo</th>
                        <th class="text-end">Límite</th>
                        <th class="text-end">Gastado</th>
                        <th class="text-end">Restante</th>
                        <th class="text-end">Recomendado hoy</th>
                        <th class="text-end">% usado</th>
                        <th>Estado</th>
                        <th>Mensaje</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($spendingLimitRows as $limit)
                        <tr>
                            <td data-plan-column="Categoría" class="fw-semibold">{{ $limit['category_name'] }}</td>
                            <td data-plan-column="Periodo">{{ $periodLabels[$limit['period_type']] ?? $limit['period_type'] }}</td>
                            <td data-plan-column="Límite" class="text-end">{{ $money($limit['limit_amount']) }}</td>
                            <td data-plan-column="Gastado" class="text-end text-danger">{{ $money($limit['spent_amount']) }}</td>
                            <td data-plan-column="Restante" class="text-end {{ $limit['remaining_amount'] <= 0 ? 'text-danger' : 'text-success' }}">{{ $money($limit['remaining_amount']) }}</td>
                            <td data-plan-column="Recomendado hoy" class="text-end fw-semibold">{{ $money($limit['recommended_today']) }}</td>
                            <td data-plan-column="% usado" class="text-end">{{ number_format((float) $limit['used_percent'], 2) }}%</td>
                            <td data-plan-column="Estado">
                                <span class="badge {{ $limitBadges[$limit['status']]['class'] }}">{{ $limitBadges[$limit['status']]['label'] }}</span>
                            </td>
                            <td data-plan-column="Mensaje" class="small text-muted">{{ $limit['message'] }}</td>
                            <td data-plan-column="Acciones" class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <form method="POST" action="{{ route('finance.spending-limits.update', $limit['id']) }}">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="category_id" value="{{ $limit['category_id'] }}">
                                        <input type="hidden" name="period_type" value="{{ $limit['period_type'] }}">
                                        <input type="hidden" name="limit_amount" value="{{ $limit['limit_amount'] }}">
                                        <input type="hidden" name="warning_threshold_percent" value="{{ $limit['warning_threshold_percent'] }}">
                                        <input type="hidden" name="is_active" value="0">
                                        <input type="hidden" name="notes" value="{{ $limit['notes'] }}">
                                        <button class="btn btn-sm btn-outline-warning" type="submit">Desactivar</button>
                                    </form>
                                    <form method="POST" action="{{ route('finance.spending-limits.destroy', $limit['id']) }}" onsubmit="return confirm('¿Eliminar este límite?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-3">Aún no tienes límites de gasto activos.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <h5 class="plan-extra" hidden>Crear un límite de gasto</h5>
        <form method="POST" action="{{ route('finance.spending-limits.store') }}" class="row g-3 align-items-end">
            @csrf
            <div class="col-md-3">
                <label class="form-label" for="spending_limit_category_id">Categoría</label>
                <select class="form-select" id="spending_limit_category_id" name="category_id" required @disabled($expenseCategories->isEmpty())>
                    <option value="">Selecciona...</option>
                    @foreach ($expenseCategories as $category)
                        <option value="{{ $category->id }}" @selected((int) old('category_id') === (int) $category->id)>
                            {{ $category->name }}@if ($category->group) · {{ $category->group }}@endif
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="spending_limit_period_type">Periodo</label>
                <select class="form-select" id="spending_limit_period_type" name="period_type" required>
                    <option value="daily" @selected(old('period_type') === 'daily')>Diario</option>
                    <option value="weekly" @selected(old('period_type', 'weekly') === 'weekly')>Semanal</option>
                    <option value="monthly" @selected(old('period_type') === 'monthly')>Mensual</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="spending_limit_amount">Monto límite</label>
                <input type="number" step="0.01" min="0.01" class="form-control" id="spending_limit_amount" name="limit_amount" value="{{ old('limit_amount') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="spending_limit_warning">Aviso %</label>
                <input type="number" step="0.01" min="1" max="100" class="form-control" id="spending_limit_warning" name="warning_threshold_percent" value="{{ old('warning_threshold_percent', 80) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="spending_limit_notes">Notas</label>
                <input type="text" class="form-control" id="spending_limit_notes" name="notes" value="{{ old('period_type') ? old('notes') : '' }}">
            </div>
            <div class="col-md-1">
                <button class="btn btn-primary w-100" type="submit" @disabled($expenseCategories->isEmpty())>
                    <i data-lucide="plus" class="me-1"></i>Crear
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card border-info plan-credit" data-plan-section="simular opciones">
    <div id="plan-simular" data-plan-section="simular" tabindex="-1" class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
            <h4 class="card-title mb-0">Comparador de crédito y efectivo</h4>
            <p class="text-muted small mb-0">Simula opciones sin crear deuda real ni mensualidades.</p>
        </div>
        <span class="badge badge-soft-info">Solo simulación</span>
    </div>
    <div class="card-body">
        <div data-plan-section="simular">
        <form data-plan-scenario method="GET" action="{{ route('finance.credit-simulation.simulate') }}" class="row g-3 align-items-end mb-3">
            <div class="col-md-3">
                <label class="form-label" for="credit_simulation_amount">Monto que necesito</label>
                <input type="number" step="0.01" min="1" class="form-control" id="credit_simulation_amount" name="amount"
                       value="{{ old('amount', $creditSimulationInput['amount'] > 0 ? $creditSimulationInput['amount'] : '') }}" required>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="credit_simulation_horizon">Horizonte</label>
                <select class="form-select" id="credit_simulation_horizon" name="horizon_days" required>
                    @foreach ($horizons as $option)
                        <option value="{{ $option }}" @selected((int) $creditSimulationInput['horizon_days'] === (int) $option)>{{ $option }} días</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="credit_simulation_strategy">Estrategia</label>
                <select class="form-select" id="credit_simulation_strategy" name="strategy" required>
                    @foreach ($creditStrategyLabels as $value => $label)
                        <option value="{{ $value }}" @selected($creditSimulationInput['strategy'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-info w-100" type="submit">
                    <i data-lucide="calculator" class="me-1"></i>Simular opciones
                </button>
            </div>
        </form>

        @if ($creditOptions->where('is_active', true)->isEmpty())
            <p class="plan-extra" hidden>Para comparar escenarios, <a href="#plan-opciones">registra o activa una opción de crédito</a>.</p>
        @endif

        @if ($creditSimulation)
            @php
                $simulatedOptionsById = collect($creditSimulation['options'])->keyBy('id');
                $recommendedCreditOption = $simulatedOptionsById->get($creditSimulation['ranking']['recommended_option_id']);
                $cheapestCreditOption = $simulatedOptionsById->get($creditSimulation['ranking']['cheapest_option_id']);
                $lowestMonthlyCreditOption = $simulatedOptionsById->get($creditSimulation['ranking']['lowest_monthly_option_id']);
                $safestFlowCreditOption = $simulatedOptionsById->get($creditSimulation['ranking']['safest_flow_option_id']);
                $simulationCards = [
                    ['label' => 'Opción recomendada', 'option' => $recommendedCreditOption, 'metric' => $recommendedCreditOption ? $recommendedCreditOption['message'] : 'Sin opción disponible'],
                    ['label' => 'Más barata', 'option' => $cheapestCreditOption, 'metric' => $cheapestCreditOption ? 'Costo ' . $money($cheapestCreditOption['total_cost']) : 'Sin opción disponible'],
                    ['label' => 'Menor mensualidad', 'option' => $lowestMonthlyCreditOption, 'metric' => $lowestMonthlyCreditOption ? $money($lowestMonthlyCreditOption['monthly_payment']) . ' al mes' : 'Sin opción disponible'],
                    ['label' => 'Flujo más seguro', 'option' => $safestFlowCreditOption, 'metric' => $safestFlowCreditOption ? 'Riesgo ' . ($riskBadges[$safestFlowCreditOption['simulation']['max_risk']]['label'] ?? $safestFlowCreditOption['simulation']['max_risk']) : 'Sin opción disponible'],
                ];
            @endphp

        <div class="plan-extra plan-scenario-title" hidden>
            <h5 class="mb-0">Escenario de {{ $money($creditSimulationInput['amount']) }} a {{ $creditSimulationInput['horizon_days'] }} días</h5>
            <a href="{{ route('finance.projection.index', ['horizonte' => $horizon]) }}#plan-simular">Limpiar simulación</a>
        </div>
            <div class="row plan-results g-2 mb-3">
                @foreach ($simulationCards as $card)
                    <div class="col-md-6 col-xl-3">
                        <div class="border rounded p-2 h-100">
                            <p class="text-muted small mb-1">{{ $card['label'] }}</p>
                            <h5 class="mb-1">{{ $card['option']['name'] ?? 'Sin resultado' }}</h5>
                            <p class="small mb-0">{{ $card['metric'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            @if (count($creditSimulation['messages']) > 0)
                <div class="row g-2 mb-3">
                    @foreach ($creditSimulation['messages'] as $message)
                        <div class="col-md-6 col-xl-4">
                            <div class="alert alert-light border mb-0 py-2 small">{{ $message }}</div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="table-responsive mb-4">
                <table data-plan-width="wide" class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th class="text-end">Monto recibido</th>
                            <th class="text-end">Total a pagar</th>
                            <th class="text-end">Costo</th>
                            <th>Plazo</th>
                            <th class="text-end">Mensualidad</th>
                            <th>Primer pago</th>
                            <th>Riesgo simulado</th>
                            <th class="text-end">Faltante colchón</th>
                            <th>Recomendación</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($creditSimulation['options'] as $option)
                            <tr>
                                <td data-plan-column="Nombre" class="fw-semibold">
                                    {{ $option['name'] }}
                                    @if (! $option['available'])
                                        <span class="badge badge-soft-secondary ms-1">No disponible</span>
                                    @endif
                                </td>
                                <td data-plan-column="Monto recibido" class="text-end">{{ $money($option['amount_received']) }}</td>
                                <td data-plan-column="Total a pagar" class="text-end">{{ $option['available'] ? $money($option['repayment_total']) : '—' }}</td>
                                <td data-plan-column="Costo" class="text-end">{{ $option['available'] ? $money($option['total_cost']) : '—' }}</td>
                                <td data-plan-column="Plazo">{{ $option['term_months'] }} mes(es)</td>
                                <td data-plan-column="Mensualidad" class="text-end">{{ $option['available'] ? $money($option['monthly_payment']) : '—' }}</td>
                                <td data-plan-column="Primer pago">{{ $option['first_payment_date'] }}</td>
                                <td data-plan-column="Riesgo simulado">
                                    @if ($option['available'])
                                        <span class="badge {{ $riskBadges[$option['simulation']['max_risk']]['class'] }}">{{ $riskBadges[$option['simulation']['max_risk']]['label'] }}</span>
                                    @else
                                        <span class="text-muted small">{{ $option['unavailable_reason'] }}</span>
                                    @endif
                                </td>
                                <td data-plan-column="Faltante colchón" class="text-end">{{ $option['available'] ? $money($option['simulation']['cash_needed_for_buffer']) : '—' }}</td>
                                <td data-plan-column="Recomendación" class="small">
                                    @if ($option['labels']['recommended'])<span class="badge badge-soft-primary me-1">Recomendada</span>@endif
                                    @if ($option['labels']['cheapest'])<span class="badge badge-soft-success me-1">Barata</span>@endif
                                    @if ($option['labels']['lowest_monthly'])<span class="badge badge-soft-info me-1">Mensualidad baja</span>@endif
                                    @if ($option['labels']['safest_flow'])<span class="badge badge-soft-warning me-1">Flujo seguro</span>@endif
                                    @unless ($option['available']){{ $option['message'] }}@endunless
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-3">No hay opciones activas para simular.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
        </div>

        <div id="plan-opciones" data-plan-section="opciones" tabindex="-1">
        <h5 class="fw-semibold mb-2">Registrar opción</h5>
        <p class="plan-extra text-muted" hidden>Al registrar una opción, se guarda en el comparador. Puedes simular con ella sin contratar un crédito ni registrar un pago.</p>
        <form method="POST" action="{{ route('finance.credit-options.store') }}" class="row g-3 align-items-end mb-4">
            @csrf
            <div class="col-md-3">
                <label class="form-label" for="credit_option_name">Nombre</label>
                <input type="text" class="form-control" id="credit_option_name" name="name" value="{{ old('name') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_provider">Proveedor</label>
                <input type="text" class="form-control" id="credit_option_provider" name="provider" value="{{ old('provider') }}">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="credit_option_account_id">Cuenta asociada</label>
                <select class="form-select" id="credit_option_account_id" name="account_id">
                    <option value="">Sin cuenta</option>
                    @foreach ($creditAccounts as $account)
                        <option value="{{ $account->id }}" @selected((int) old('account_id') === (int) $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_available_amount">Disponible</label>
                <input type="number" step="0.01" min="0.01" class="form-control" id="credit_option_available_amount" name="available_amount" value="{{ old('available_amount') }}" required>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_min_amount">Mínimo</label>
                <input type="number" step="0.01" min="0" class="form-control" id="credit_option_min_amount" name="min_amount" value="{{ old('min_amount', 0) }}">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="credit_option_cost_type">Tipo de costo</label>
                <select class="form-select" id="credit_option_cost_type" name="cost_type" required>
                    @foreach ($creditCostLabels as $value => $label)
                        <option value="{{ $value }}" @selected(old('cost_type', 'total_percent') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_cost_percent">Porcentaje</label>
                <input type="number" step="0.0001" min="0" class="form-control" id="credit_option_cost_percent" name="cost_percent" value="{{ old('cost_percent', 0) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_fixed_fee">Comisión fija</label>
                <input type="number" step="0.01" min="0" class="form-control" id="credit_option_fixed_fee" name="fixed_fee" value="{{ old('fixed_fee', 0) }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_term_months">Meses</label>
                <input type="number" min="1" max="60" class="form-control" id="credit_option_term_months" name="term_months" value="{{ old('term_months', 1) }}" required>
            </div>
            <div class="col-md-1">
                <label class="form-label" for="credit_option_payment_day">Día</label>
                <input type="number" min="1" max="31" class="form-control" id="credit_option_payment_day" name="payment_day" value="{{ old('payment_day') }}">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="credit_option_notes">Notas</label>
                <input type="text" class="form-control" id="credit_option_notes" name="notes" value="{{ old('cost_type') ? old('notes') : '' }}">
            </div>
            <div class="col-md-2">
                <button class="btn btn-primary w-100" type="submit">
                    <i data-lucide="plus" class="me-1"></i>Registrar
                </button>
            </div>
        </form>

        <h5 class="fw-semibold mb-2">Opciones registradas</h5>
        <div class="table-responsive">
            <table data-plan-width="normal" class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th class="text-end">Disponible</th>
                        <th>Costo</th>
                        <th>Plazo</th>
                        <th>Día de pago</th>
                        <th>Estado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($creditOptions as $option)
                        <tr>
                            <td data-plan-column="Nombre" class="fw-semibold">
                                {{ $option->name }}
                                @if ($option->provider)<span class="text-muted small">({{ $option->provider }})</span>@endif
                            </td>
                            <td data-plan-column="Disponible" class="text-end">{{ $money($option->available_amount) }}</td>
                            <td data-plan-column="Costo">
                                {{ $creditCostLabels[$option->cost_type] ?? $option->cost_type }}
                                @if ((float) $option->cost_percent > 0) · {{ number_format((float) $option->cost_percent, 2) }}%@endif
                                @if ((float) $option->fixed_fee > 0) · {{ $money($option->fixed_fee) }}@endif
                            </td>
                            <td data-plan-column="Plazo">{{ $option->term_months }} mes(es)</td>
                            <td data-plan-column="Día de pago">{{ $option->payment_day ?: ($option->account?->payment_day ?: 15) }}</td>
                            <td data-plan-column="Estado">
                                <span class="badge {{ $option->is_active ? 'badge-soft-success' : 'badge-soft-secondary' }}">{{ $option->is_active ? 'Activo' : 'Inactivo' }}</span>
                            </td>
                            <td data-plan-column="Acciones" class="text-end">
                                <div class="d-flex justify-content-end gap-1">
                                    <form method="POST" action="{{ route('finance.credit-options.update', $option) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="name" value="{{ $option->name }}">
                                        <input type="hidden" name="provider" value="{{ $option->provider }}">
                                        <input type="hidden" name="account_id" value="{{ $option->account_id }}">
                                        <input type="hidden" name="available_amount" value="{{ $option->available_amount }}">
                                        <input type="hidden" name="min_amount" value="{{ $option->min_amount }}">
                                        <input type="hidden" name="cost_type" value="{{ $option->cost_type }}">
                                        <input type="hidden" name="cost_percent" value="{{ $option->cost_percent }}">
                                        <input type="hidden" name="fixed_fee" value="{{ $option->fixed_fee }}">
                                        <input type="hidden" name="term_months" value="{{ $option->term_months }}">
                                        <input type="hidden" name="payment_day" value="{{ $option->payment_day }}">
                                        <input type="hidden" name="notes" value="{{ $option->notes }}">
                                        <input type="hidden" name="is_active" value="{{ $option->is_active ? 0 : 1 }}">
                                        <button class="btn btn-sm btn-outline-warning" type="submit">{{ $option->is_active ? 'Desactivar' : 'Activar' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('finance.credit-options.destroy', $option) }}" onsubmit="return confirm('¿Eliminar esta opción?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" type="submit">Eliminar</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-3">Aún no tienes opciones registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="plan-extra mb-0 mt-3" hidden><a href="#plan-simular">Ir al simulador</a></p>
        </div>
    </div>
</div>

<div class="card" id="plan-diario" data-plan-section="diario" tabindex="-1">
    <div class="card-header">
        <h4 class="card-title mb-0">Proyección diaria</h4>
        <p class="plan-extra text-muted small mb-0 mt-1" hidden>El saldo seguro excluye los ingresos por cobrar. El proyectado los incluye según tu configuración.</p>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table data-plan-width="wide" class="table table-hover mb-0 table-sm align-middle">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th class="text-end">Inicial seguro</th>
                        <th class="text-end">Inicial proyectado</th>
                        <th class="text-end">Ingresos</th>
                        <th class="text-end">Pagos</th>
                        <th class="text-end">Mensualidades</th>
                        <th class="text-end">Final seguro</th>
                        <th class="text-end">Final proyectado</th>
                        <th class="text-end">vs. colchón</th>
                        <th>Riesgo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($projection['days'] as $day)
                        @php($hasEvents = count($day['incomes']) + count($day['payments']) + count($day['installments']) > 0)
                        <tr>
                            <td data-plan-column="Fecha">
                                @if ($hasEvents)
                                    <button type="button" class="btn btn-sm btn-link p-0 me-1 align-baseline" data-bs-toggle="collapse" data-bs-target="#day-detail-{{ $day['date'] }}" aria-expanded="false" title="Ver detalle del día" aria-controls="day-detail-{{ $day['date'] }}" aria-label="Detalle del {{ $day['date'] }}">
                                        <i data-lucide="chevron-down" class="fs-16"></i>
                                    </button>
                                @endif
                                {{ $day['weekday_label'] }}
                            </td>
                            <td data-plan-column="Inicial seguro" class="text-end">{{ $money($day['opening_safe']) }}</td>
                            <td data-plan-column="Inicial proyectado" class="text-end text-muted">{{ $money($day['opening_projected']) }}</td>
                            <td data-plan-column="Ingresos" class="text-end {{ $day['income_total'] > 0 ? 'text-success' : 'text-muted' }}">{{ $day['income_total'] > 0 ? '+' . $money($day['income_total']) : '—' }}</td>
                            <td data-plan-column="Pagos" class="text-end {{ $day['payment_total'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $day['payment_total'] > 0 ? '−' . $money($day['payment_total']) : '—' }}</td>
                            <td data-plan-column="Mensualidades" class="text-end {{ $day['installment_total'] > 0 ? 'text-danger' : 'text-muted' }}">{{ $day['installment_total'] > 0 ? '−' . $money($day['installment_total']) : '—' }}</td>
                            <td data-plan-column="Final seguro" class="text-end fw-semibold {{ $day['closing_safe'] < $meta['buffer'] ? 'text-danger' : '' }}">{{ $money($day['closing_safe']) }}</td>
                            <td data-plan-column="Final proyectado" class="text-end {{ $day['closing_projected'] < $meta['buffer'] ? 'text-danger' : 'text-muted' }}">{{ $money($day['closing_projected']) }}</td>
                            <td data-plan-column="vs. colchón" class="text-end {{ $day['buffer_gap_safe'] < 0 ? 'text-danger' : 'text-success' }}">
                                {{ ($day['buffer_gap_safe'] < 0 ? '−' : '+') . $money(abs($day['buffer_gap_safe'])) }}
                            </td>
                            <td data-plan-column="Riesgo">
                                <span class="badge {{ $riskBadges[$day['risk']]['class'] }}">{{ $riskBadges[$day['risk']]['label'] }}</span>
                            </td>
                        </tr>
                        @if ($hasEvents)
                            <tr>
                                <td colspan="10" class="p-0 border-0">
                                    <div class="collapse" id="day-detail-{{ $day['date'] }}">
                                        <div class="p-3 bg-body-tertiary small">
                                            @foreach ($day['incomes'] as $income)
                                                <div class="d-flex justify-content-between">
                                                    <span>
                                                        <i data-lucide="arrow-down-left" class="me-1 text-success"></i>{{ $income['name'] }}
                                                        @if ($income['is_overdue'])<span class="badge badge-soft-danger ms-1">Vencido</span>@endif
                                                    </span>
                                                    <span class="text-success">+{{ $money($income['amount']) }}</span>
                                                </div>
                                            @endforeach
                                            @foreach ($day['payments'] as $payment)
                                                <div class="d-flex justify-content-between">
                                                    <span>
                                                        <i data-lucide="arrow-up-right" class="me-1 text-danger"></i>{{ $payment['name'] }}
                                                        @if ($payment['is_overdue'])<span class="badge badge-soft-danger ms-1">Vencido</span>@endif
                                                        @unless ($payment['has_due_date'])<span class="badge badge-soft-secondary ms-1">Sin fecha</span>@endunless
                                                    </span>
                                                    <span class="text-danger">−{{ $money($payment['amount']) }}</span>
                                                </div>
                                            @endforeach
                                            @foreach ($day['installments'] as $installment)
                                                <div class="d-flex justify-content-between">
                                                    <span>
                                                        <i data-lucide="credit-card" class="me-1 text-danger"></i>{{ $installment['credit_name'] }} ({{ $installment['installment_label'] }})
                                                        @if ($installment['is_overdue'])<span class="badge badge-soft-danger ms-1">Vencido</span>@endif
                                                    </span>
                                                    <span class="text-danger">−{{ $money($installment['amount']) }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card" id="plan-ajustes" data-plan-section="ajustes" tabindex="-1">
    <div class="card-header">
        <h4 class="card-title mb-0">Configuración</h4>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('finance.projection.settings') }}" class="row g-3 align-items-end">
            @csrf
            <div class="col-md-4">
                <label class="form-label" for="minimum_buffer">Colchón mínimo</label>
                <input type="number" step="0.01" min="0" class="form-control" id="minimum_buffer" name="minimum_buffer"
                       value="{{ old('minimum_buffer', $settings?->minimum_buffer ?? 0) }}" required>
                <div class="form-text">La proyección marca riesgo cuando el saldo cae debajo de este monto.</div>
            </div>
            <div class="col-md-5">
                <input type="hidden" name="count_overdue_income" value="0">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="count_overdue_income" name="count_overdue_income" value="1"
                           @checked(old('count_overdue_income', $settings?->count_overdue_income ?? false))>
                    <label class="form-check-label" for="count_overdue_income">
                        Contar ingresos vencidos en el saldo proyectado (día 1)
                    </label>
                </div>
                <div class="form-text">Nunca entran al saldo seguro.</div>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100" type="submit">
                    <i data-lucide="save" class="me-1"></i>Guardar
                </button>
            </div>
        </form>
    </div>
</div>
</div>
@endsection
