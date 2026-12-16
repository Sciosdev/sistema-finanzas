@php
    // Ruta, icono, etiqueta y, en su caso, acceso exclusivo del propietario.
    $destinations = [
        ['dashboard', 'layout-dashboard', 'Resumen'],
        ['movements.index', 'list-plus', 'Movimientos'],
        ['reports.index', 'bar-chart-3', 'Reportes'],
        ['imports.historical.index', 'file-input', 'Importar histórico'],
        ['monthly-review.index', 'spell-check-2', 'Revisión mensual'],
        ['pending.index', 'list-checks', 'Pendientes'],
        ['cuts.index', 'scale', 'Cortes'],
        ['projection.index', 'calendar-range', 'Planificador'],
        ['planned.index', 'calendar-check', 'Flujo planeado'],
        ['expected-incomes.index', 'calendar-plus', 'Ingresos esperados'],
        ['reminders.index', 'bell-ring', 'Recordatorios'],
        ['credits.index', 'credit-card', 'Créditos'],
        ['san-juan.index', 'home', 'San Juan'],
        ['categories.index', 'tags', 'Categorías'],
        ['users.index', 'users', 'Usuarios', true],
        ['security.index', 'shield-check', 'Seguridad', true],
        ['health.index', 'activity', 'Diagnóstico', true],
        ['accounts.index', 'wallet-cards', 'Cuentas'],
        ['operations.index', 'settings-2', 'Operación'],
    ];
    $owner = auth()->user()?->isFinanceOwner();
@endphp
<nav class="main-nav" id="finance-sidebar" aria-label="Menú principal">
     <div class="d-flex justify-content-between main-logo-box">
          <div class="logo-box">
               <a href="{{ route('finance.dashboard') }}" class="logo-dark">
                    @includeWhen($financeAppearance ?? false, 'layouts.partials.orbita-mark')
                    <img src="/images/logo-sm.png" class="logo-sm" alt="logo sm">
                    <span class="logo-lg fw-bold text-dark fs-20">Finanzas</span>
               </a>

               <a href="{{ route('finance.dashboard') }}" class="logo-light">
                    @includeWhen($financeAppearance ?? false, 'layouts.partials.orbita-mark')
                    <img src="/images/logo-sm.png" class="logo-sm" alt="logo sm">
                    <span class="logo-lg fw-bold text-white fs-20">Finanzas</span>
               </a>
          </div>

          <button type="button" class="btn btn-link d-flex button-sm-hover button-toggle-menu" aria-controls="finance-sidebar" aria-label="Mostrar menú completo" aria-expanded="false">
               <i data-lucide="menu" class="button-sm-hover-icon"></i>
          </button>
     </div>

     @if ($financeAppearance ?? false)
          {{-- En teléfono, Más mantiene el selector a la vista aunque la lista se desplace. --}}
          <div class="finance-menu-appearance d-md-none">
               @include('layouts.partials.appearance-picker')
          </div>
          <div class="finance-rail" role="group" aria-label="Acciones rápidas" hidden>
               <a href="{{ route('finance.movements.index', ['capture' => 1]) }}#nuevo-movimiento" title="Capturar movimiento" aria-label="Capturar movimiento">
                    <i data-lucide="plus"></i>
               </a>
               <a href="{{ route('finance.pending.index') }}" title="Pendientes" aria-label="Pendientes"><i data-lucide="list-checks"></i></a>
               <a href="{{ route('finance.projection.index') }}" title="Planificador" aria-label="Planificador"><i data-lucide="calendar-range"></i></a>
               <a href="{{ route('finance.reports.index') }}" title="Reportes" aria-label="Reportes"><i data-lucide="bar-chart-3"></i></a>
               <button type="button" data-rail-theme title="Tema claro / oscuro" aria-label="Tema claro / oscuro">
                    <i data-lucide="sun-moon"></i>
               </button>
          </div>
     @endif

     <div class="h-100 finance-menu-scroll" data-simplebar>
          <ul class="navbar-nav" id="navbar-nav">
               <li class="menu-title">Sistema</li>

               @foreach ($destinations as $destination)
                    @continue(($destination[3] ?? false) && ! $owner)
                    @php
                        [$name, $icon, $label] = $destination;
                        $current = $name === 'dashboard'
                            ? request()->routeIs('finance.dashboard', 'root', 'dashboard.index')
                            : request()->routeIs('finance.'.str($name)->beforeLast('.index').'.*');
                    @endphp
                    <li @class(['menu-item', 'active' => $current])>
                         <a @class(['menu-link', 'active' => $current]) href="{{ route('finance.'.$name) }}"
                            aria-label="{{ $label }}" title="{{ $label }}" @if ($current) aria-current="page" @endif>
                              <span class="nav-icon"><i data-lucide="{{ $icon }}"></i></span>
                              <span class="nav-text">{{ $label }}</span>
                         </a>
                    </li>
               @endforeach

               <li class="menu-title">Cuenta</li>

               {{-- Solo en teléfono: el topbar se oculta, así que el cambio de tema
                    vive aquí. Dispara el toggle real del topbar (#light-dark-mode). --}}
               <li class="menu-item d-md-none">
                    <button type="button" class="menu-link border-0 bg-transparent w-100 text-start js-theme-toggle">
                         <span class="nav-icon">
                              <i data-lucide="sun-moon"></i>
                         </span>
                         <span class="nav-text">Tema claro / oscuro</span>
                    </button>
               </li>

               <li class="menu-item">
                    <form method="POST" action="{{ route('logout') }}">
                         @csrf
                         <button type="submit" aria-label="Salir" title="Salir" class="menu-link border-0 bg-transparent w-100 text-start">
                              <span class="nav-icon">
                                   <i data-lucide="log-out"></i>
                              </span>
                              <span class="nav-text">Salir</span>
                         </button>
                    </form>
               </li>
          </ul>

          {{-- Marcador de versión para verificar el despliegue (GitHub -> cPanel
               pull -> sitio). Si en el sitio en vivo ves esta versión, el deploy
               llegó correctamente. --}}
          <div class="text-center text-muted small py-3" style="opacity:.55; letter-spacing:.03em;">
               v{{ config('finance.version') }}
          </div>
     </div>
</nav>

<script>
    // El botón de tema del menú lateral (móvil) reusa el toggle real del topbar.
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.js-theme-toggle, [data-rail-theme]').forEach(function (el) {
            el.addEventListener('click', function () {
                var real = document.getElementById('light-dark-mode');
                if (real) {
                    real.click();
                }
            });
        });
    });
</script>
