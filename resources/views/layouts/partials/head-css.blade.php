@yield('css')
@vite(['resources/scss/app.scss'])
@vite(['resources/js/config.js'])
<link rel="stylesheet" href="{{ asset('css/finance-mobile.css') }}?v={{ config('finance.version') }}">
@yield('css-after')
@php
    $isSummary = request()->routeIs('root', 'dashboard.index', 'finance.dashboard');
    $hasDailyForms = $isSummary || request()->routeIs('finance.cuts.index', 'finance.movements.*');
@endphp
@if ($hasDailyForms)
    <script defer src="{{ asset('js/finance-daily.js') }}?v={{ config('finance.version') }}"></script>
@endif
@if ($financeAppearance ?? false)
    {{-- Aplicar la preferencia antes de pintar la página, sin depender del JS del tema. --}}
    <link rel="stylesheet" href="{{ asset('css/finance-appearance.css') }}?v={{ config('finance.version') }}">
    @if ($hasDailyForms)
        <link rel="stylesheet" href="{{ asset('css/finance-movements.css') }}?v={{ config('finance.version') }}">
    @endif
    @if ($isSummary || request()->routeIs('finance.cuts.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-cuts.css') }}?v={{ config('finance.version') }}">
    @endif
    @if (request()->routeIs('finance.operations.index', 'finance.users.index', 'finance.security.index', 'finance.health.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-admin.css') }}?v={{ config('finance.version') }}">
        @if (request()->routeIs('finance.security.index'))
            <link rel="stylesheet" href="{{ asset('css/finance-security.css') }}?v={{ config('finance.version') }}">
            <script defer src="{{ asset('js/finance-security.js') }}?v={{ config('finance.version') }}"></script>
        @else
            <link rel="stylesheet" href="{{ asset('css/finance-operations.css') }}?v={{ config('finance.version') }}">
        @endif
    @elseif (request()->routeIs('finance.reports.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-reports.css') }}?v={{ config('finance.version') }}">
    @elseif (request()->routeIs('finance.pending.index', 'finance.monthly-review.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-review.css') }}?v={{ config('finance.version') }}">
    @elseif (request()->routeIs('finance.imports.historical.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-imports.css') }}?v={{ config('finance.version') }}">
        <script defer src="{{ asset('js/finance-imports.js') }}?v={{ config('finance.version') }}"></script>
    @elseif (request()->routeIs('finance.credits.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-credits.css') }}?v={{ config('finance.version') }}">
        <link rel="stylesheet" href="{{ asset('css/finance-credit-details.css') }}?v={{ config('finance.version') }}">
    @elseif (request()->routeIs('finance.projection.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-projection.css') }}?v={{ config('finance.version') }}">
        <script defer src="{{ asset('js/finance-projection.js') }}?v={{ config('finance.version') }}"></script>
    @elseif (request()->routeIs('finance.planned.index', 'finance.expected-incomes.index'))
        <script defer src="{{ asset('js/finance-flow.js') }}?v={{ config('finance.version') }}"></script>
        <link rel="stylesheet" href="{{ asset('css/finance-flow.css') }}?v={{ config('finance.version') }}">
    @elseif (request()->routeIs('finance.planned.copy-preview', 'finance.expected-incomes.copy-preview', 'finance.planned.link', 'finance.expected-incomes.link'))
        <link rel="stylesheet" href="{{ asset('css/finance-flow-review.css') }}?v={{ config('finance.version') }}">
    @elseif (request()->routeIs('finance.san-juan.index', 'finance.reminders.index'))
        <link rel="stylesheet" href="{{ asset('css/finance-agenda.css') }}?v={{ config('finance.version') }}">
    @endif
    <script src="{{ asset('js/finance-appearance.js') }}?v={{ config('finance.version') }}"></script>
@endif
