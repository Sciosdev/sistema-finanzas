{{-- En teléfono (<768px) el topbar entero se oculta: sus opciones (tema,
     Resumen, Diagnóstico, Salir) viven en el menú lateral que abre "Más". --}}
<header class="topbar d-none d-md-flex">
     <div class="container-fluid">
          <div class="navbar-header">
               {{-- En teléfono (<768px) estos botones se ocultan: la barra inferior
                    ya trae "Más" (menú) y "Capturar". En tablet/escritorio se mantienen. --}}
               <div class="d-none d-md-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary button-toggle-menu d-xl-none" aria-controls="finance-sidebar" aria-label="Mostrar menú" aria-expanded="false">
                         <i data-lucide="menu" class="me-1"></i>Menú
                    </button>
                    <a href="{{ route('finance.dashboard') }}" class="btn btn-sm btn-outline-primary">
                         <i data-lucide="plus" class="me-1"></i>Capturar
                    </a>
               </div>

               <div class="d-flex align-items-center gap-2 ms-auto">
                    @includeWhen($financeAppearance ?? false, 'layouts.partials.appearance-picker')
                    <div class="dropdown topbar-item">
                         <button type="button" aria-label="Menú de cuenta" class="topbar-button p-0 border-0 bg-transparent" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                              <span class="d-flex align-items-center gap-2">
                                   <span class="avatar-sm rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center">
                                        {{ strtoupper(substr(auth()->user()?->name ?? 'A', 0, 1)) }}
                                   </span>
                                   <span class="d-lg-flex flex-column gap-1 d-none">
                                        <span class="my-0 text-reset fs-14">{{ auth()->user()?->name ?? 'Usuario' }}</span>
                                   </span>
                              </span>
                         </button>
                         <div class="dropdown-menu dropdown-menu-end">
                              <button type="button" id="light-dark-mode" class="dropdown-item d-flex align-items-center">
                                   <i data-lucide="moon" class="light-mode fs-16 text-muted me-2"></i>
                                   <i data-lucide="sun" class="dark-mode fs-16 text-muted me-2"></i>
                                   <span class="align-middle">Tema claro / oscuro</span>
                              </button>
                              <div class="dropdown-divider my-1"></div>
                              <a class="dropdown-item" href="{{ route('finance.dashboard') }}">
                                   <i data-lucide="layout-dashboard" class="fs-16 text-muted align-middle me-2"></i><span class="align-middle">Resumen</span>
                              </a>
                              @if (auth()->user()?->isFinanceOwner())
                              <a class="dropdown-item" href="{{ route('finance.health.index') }}">
                                   <i data-lucide="activity" class="fs-16 text-muted align-middle me-2"></i><span class="align-middle">Diagnóstico</span>
                              </a>
                              @endif
                              <div class="dropdown-divider my-1"></div>
                              <form method="POST" action="{{ route('logout') }}">
                                   @csrf
                                   <button type="submit" class="dropdown-item">
                                        <i data-lucide="log-out" class="fs-16 text-muted align-middle me-2"></i><span class="align-middle">Salir</span>
                                   </button>
                              </form>
                         </div>
                    </div>
               </div>
          </div>
     </div>
</header>
