{{-- Barra inferior de pestañas (solo teléfono). El botón "Más" reusa el
     offcanvas del menú lateral vía la clase button-toggle-menu (layout.js). --}}
@php
    $onSummary = request()->routeIs('finance.dashboard', 'root', 'dashboard.index');
    $onMovements = request()->routeIs('finance.movements.*');
    $onCapture = request()->routeIs('finance.movements.index') && request()->boolean('capture');
    $onCuts = request()->routeIs('finance.cuts.*');
@endphp
<nav class="finance-bottom-nav d-md-none" aria-label="Navegación rápida">
    <a href="{{ route('finance.dashboard') }}"
       @class(['finance-bottom-nav-item', 'active' => $onSummary])
       @if ($onSummary) aria-current="page" @endif>
        <i data-lucide="layout-dashboard"></i><span>Resumen</span>
    </a>
    <a href="{{ route('finance.movements.index') }}"
       @class(['finance-bottom-nav-item', 'active' => $onMovements])
       @if ($onMovements && ! $onCapture) aria-current="page" @endif>
        <i data-lucide="list-plus"></i><span>Movim.</span>
    </a>
    <a href="{{ route('finance.movements.index', ['capture' => 1]) }}#nuevo-movimiento"
       class="finance-bottom-nav-item finance-bottom-nav-capture" aria-label="Capturar movimiento"
       @if ($onCapture) aria-current="location" @endif>
        <span class="finance-bottom-nav-fab"><i data-lucide="plus"></i></span>
        <span>Capturar</span>
    </a>
    <a href="{{ route('finance.cuts.index') }}"
       @class(['finance-bottom-nav-item', 'active' => $onCuts])
       @if ($onCuts) aria-current="page" @endif>
        <i data-lucide="scale"></i><span>Cortes</span>
    </a>
    <button type="button" class="finance-bottom-nav-item button-toggle-menu" aria-controls="finance-sidebar" aria-label="Más opciones" aria-expanded="false">
        <i data-lucide="menu"></i><span>Más</span>
    </button>
</nav>
