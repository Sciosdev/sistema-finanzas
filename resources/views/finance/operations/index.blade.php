@extends('layouts.vertical', ['title' => 'Operación'])

@section('content')
@include('finance.partials.flash')

<section class="finance-admin finance-operations" aria-labelledby="operations-title">
    <div class="row align-items-center mb-3 operations-heading">
        <header class="col-md-8 admin-heading">
            <h1 id="operations-title" class="h4 mb-0 fw-semibold">Operación diaria</h1>
            <span class="admin-role" hidden>Consulta general</span>
            <p class="text-muted mb-0">Revisa los avisos de este navegador y accede a tus tareas del día.</p>
        </header>
        <div class="col-md-4 text-md-end mt-2 mt-md-0">
            <a href="{{ route('finance.reminders.index') }}" class="btn btn-outline-primary" data-ob-action="secondary">
                <i data-lucide="bell-ring" class="me-1" aria-hidden="true"></i>Recordatorios
            </a>
        </div>
    </div>

    <div class="row g-3 operations-grid">
        <div class="col-xl-6">
            <div class="card h-100 operations-notifications">
                <div class="card-header">
                    <h2 class="h4 card-title mb-0">Notificaciones web</h2>
                </div>
                <div class="card-body">
                    <p class="text-muted">Activa los avisos en este navegador y prueba uno en tu dispositivo.</p>
                    <dl class="operations-states">
                        <div>
                            <dt>App web</dt>
                            <dd><span class="badge badge-soft-info" id="financeServiceWorkerStatus" role="status">Revisando service worker</span></dd>
                        </div>
                        <div>
                            <dt>Permiso de avisos</dt>
                            <dd><span class="badge badge-soft-info" id="financeNotificationStatus">Por comprobar</span></dd>
                        </div>
                    </dl>
                    <div class="d-flex flex-wrap gap-2 operations-actions">
                        <button type="button" class="btn btn-primary" id="financeNotificationPermission" data-ob-action="primary">
                            <i data-lucide="bell" class="me-1" aria-hidden="true"></i>Activar permiso
                        </button>
                        <button type="button" class="btn btn-outline-primary" id="financeNotificationTest" data-ob-action="secondary">
                            Probar aviso
                        </button>
                    </div>
                    <p class="mt-2 mb-0" role="status" id="financeNotificationResult"></p>
                    <div class="alert {{ $isSecureContextHint ? 'alert-success' : 'alert-warning' }} mt-3 mb-0">
                        {{ $isSecureContextHint ? 'La conexión permite probar los avisos locales y la instalación.' : 'Abre la aplicación mediante HTTPS o localhost para instalarla y probar los avisos.' }}
                    </div>
                    <p class="text-muted small mb-0 mt-3">La instalación usa un manifest y un service worker. Los avisos enviados desde un servidor requieren HTTPS y llaves VAPID.</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card h-100 operations-guide">
                <div class="card-header">
                    <h2 class="h4 card-title mb-0">Ubuntu + Tailscale</h2>
                </div>
                <div class="card-body">
                    <p class="text-muted">Para acceder a Finanzas en una red privada sin IP fija, puedes usar estos componentes.</p>
                    <ul class="mb-0">
                        <li>Ubuntu con PHP 8.3+, Composer, MySQL o MariaDB y Nginx o Apache.</li>
                        <li>Tailscale con una sesión iniciada en la misma red privada.</li>
                        <li>Un dominio interno como <code>finanzas.tailnet.ts.net</code> o una IP de Tailscale.</li>
                        <li>HTTPS con <code>tailscale cert</code> para usar avisos web fuera de localhost.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card h-100 operations-guide">
                <div class="card-header">
                    <h2 class="h4 card-title mb-0">GitHub</h2>
                </div>
                <div class="card-body">
                    @can('finance.owner')
                        <p class="text-muted">
                            Repositorio local
                            @if ($gitInitialized)
                                <span class="badge badge-soft-success">Git iniciado</span>
                            @else
                                <span class="badge badge-soft-warning">Sin carpeta .git</span>
                            @endif
                        </p>
                    @endcan
                    <p class="text-muted">Guía para guardar una copia privada del código.</p>
                    <ol class="mb-0">
                        <li>Inicializar Git en el proyecto si todavía hace falta.</li>
                        <li>Crear un repositorio privado en GitHub.</li>
                        <li>Excluir <code>.env</code>, credenciales, respaldos y datos personales con <code>.gitignore</code>.</li>
                        <li>Revisar los archivos, registrar los cambios y enviarlos al repositorio.</li>
                    </ol>
                    <p class="text-muted mt-3 mb-0">Esta guía es de consulta. La página no ejecuta comandos de Git ni publica archivos.</p>
                </div>
            </div>
        </div>

        <div class="col-xl-6 operations-tasks">
            <nav class="card h-100 admin-hero" aria-labelledby="operations-tasks-title">
                <div class="card-header">
                    <h2 id="operations-tasks-title" class="h4 card-title mb-0">Uso diario recomendado</h2>
                </div>
                <div class="card-body">
                    <ul class="mb-0">
                        <li><a href="{{ route('finance.movements.index') }}"><i data-lucide="list-plus" aria-hidden="true"></i>Registrar movimientos<i data-lucide="arrow-up-right" aria-hidden="true"></i></a></li>
                        <li><a href="{{ route('finance.cuts.index') }}"><i data-lucide="calculator" aria-hidden="true"></i>Conciliar el corte diario<i data-lucide="arrow-up-right" aria-hidden="true"></i></a></li>
                        <li><a href="{{ route('finance.planned.index') }}"><i data-lucide="calendar-check" aria-hidden="true"></i>Revisar pagos planeados<i data-lucide="arrow-up-right" aria-hidden="true"></i></a></li>
                        <li><a href="{{ route('finance.expected-incomes.index') }}"><i data-lucide="wallet" aria-hidden="true"></i>Consultar ingresos esperados<i data-lucide="arrow-up-right" aria-hidden="true"></i></a></li>
                        @can('finance.owner')
                            <li><a href="{{ route('finance.security.index') }}"><i data-lucide="shield-check" aria-hidden="true"></i>Revisar respaldos en Seguridad<i data-lucide="arrow-up-right" aria-hidden="true"></i></a></li>
                        @endcan
                    </ul>
                </div>
            </nav>
        </div>
    </div>
</section>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const permissionButton = document.getElementById('financeNotificationPermission');
        const testButton = document.getElementById('financeNotificationTest');
        const workerStatus = document.getElementById('financeServiceWorkerStatus');
        const permissionStatus = document.getElementById('financeNotificationStatus');
        const result = document.getElementById('financeNotificationResult');

        function setStatus(element, message, color) {
            element.textContent = message;
            element.className = 'badge badge-soft-' + color;
        }

        async function checkWorker() {
            if (!('serviceWorker' in navigator)) {
                setStatus(workerStatus, 'Navegador sin soporte PWA', 'warning');
                return;
            }
            // Si el navegador impide el registro, ready puede permanecer pendiente.
            const timer = setTimeout(() => setStatus(workerStatus, 'Activación pendiente', 'warning'), 5000);
            try {
                await navigator.serviceWorker.ready;
                setStatus(workerStatus, 'Service worker activo', 'success');
            } catch {
                setStatus(workerStatus, 'Service worker no disponible', 'warning');
            } finally {
                clearTimeout(timer);
            }
        }

        function checkPermission() {
            if (!('Notification' in window)) {
                setStatus(permissionStatus, 'No disponible', 'warning');
            } else if (Notification.permission === 'granted') {
                setStatus(permissionStatus, 'Activo', 'success');
            } else if (Notification.permission === 'denied') {
                setStatus(permissionStatus, 'Bloqueado', 'warning');
            } else {
                setStatus(permissionStatus, 'Sin activar', 'info');
            }
        }

        checkWorker();
        checkPermission();
        window.addEventListener('focus', checkPermission);

        permissionButton.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                result.textContent = 'Las notificaciones web no están disponibles en este navegador.';
                return;
            }
            permissionButton.disabled = true;
            try {
                const permission = await Notification.requestPermission();
                result.textContent = permission === 'granted' ? 'Permiso activado.' :
                    permission === 'denied' ? 'Activa los avisos en los permisos de este sitio.' : 'Permiso no activado.';
            } catch {
                result.textContent = 'No se pudo solicitar el permiso. Revisa la configuración del sitio.';
            } finally {
                permissionButton.disabled = false;
                checkPermission();
            }
        });

        testButton.addEventListener('click', async () => {
            checkPermission();
            if (!('Notification' in window)) {
                result.textContent = 'Las notificaciones web no están disponibles en este navegador.';
                return;
            }
            if (Notification.permission !== 'granted') {
                result.textContent = 'Primero activa el permiso de notificaciones.';
                return;
            }

            testButton.disabled = true;
            const options = { body: 'Revisa tus pagos, ingresos o recordatorios próximos.' };
            try {
                // En móvil el aviso local puede requerir un service worker activo.
                const registration = await navigator.serviceWorker?.getRegistration?.();
                if (registration?.active && registration.showNotification) {
                    await registration.showNotification('Finanzas', options);
                } else {
                    new Notification('Finanzas', options);
                }
                result.textContent = 'Se solicitó un aviso de prueba en este dispositivo.';
            } catch {
                result.textContent = 'No se pudo mostrar el aviso. Revisa los permisos del sitio e inténtalo de nuevo.';
            } finally {
                testButton.disabled = false;
            }
        });
    });
</script>
@endsection
