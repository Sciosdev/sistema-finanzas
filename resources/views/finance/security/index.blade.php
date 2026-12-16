@extends('layouts.vertical', ['title' => 'Seguridad'])

@section('content')
@php
    $bytes = function ($value) {
        $value = (float) $value;

        if ($value >= 1048576) {
            return number_format($value / 1048576, 2) . ' MB';
        }

        if ($value >= 1024) {
            return number_format($value / 1024, 2) . ' KB';
        }

        return number_format($value, 0) . ' B';
    };

    $dateTime = fn ($value) => $value ? $value->format('Y-m-d H:i') : '-';
    $snapshotRecoveryDays = (int) ($snapshotRecoveryDays ?? 30);
    $snapshotRecoveryUntil = fn ($snapshot) => $snapshot->created_at
        ? $snapshot->created_at->copy()->addDays($snapshotRecoveryDays)
        : null;
    $snapshotStatus = function ($snapshot) use ($snapshotRecoveryUntil) {
        if ($snapshot->restored_at) {
            return ['label' => 'Restaurado', 'class' => 'badge-soft-success', 'recoverable' => false];
        }

        if (! $snapshot->expires_at->lt(now())) {
            return ['label' => 'Deshacer rápido', 'class' => 'badge-soft-warning', 'recoverable' => true];
        }

        $recoveryUntil = $snapshotRecoveryUntil($snapshot);
        if ($recoveryUntil && ! $recoveryUntil->lt(now())) {
            return ['label' => 'Recuperable', 'class' => 'badge-soft-primary', 'recoverable' => true];
        }

        return ['label' => 'Fuera de plazo', 'class' => 'badge-soft-danger', 'recoverable' => false];
    };
    $snapshotType = fn ($type) => match ($type) {
        'movement' => 'Movimiento',
        'planned_payment' => 'Pago planeado',
        'expected_income' => 'Ingreso esperado',
        'category' => 'Categoría',
        'rental_contract' => 'Renta',
        'credit_purchase' => 'Crédito',
        'credit_installment' => 'Mensualidad',
        'credit_free_payment' => 'Abono libre',
        default => $type,
    };
    $snapshotLabel = function ($snapshot) {
        $payload = $snapshot->payload ?? [];
        $relations = $snapshot->relations_payload ?? [];

        if ($snapshot->entity_type === 'credit_installment') {
            $creditName = $relations['credit']['name'] ?? null;
            $number = $payload['installment_number'] ?? null;
            $period = ! empty($payload['period_month']) ? substr((string) $payload['period_month'], 0, 7) : null;

            return collect([
                $creditName,
                'Mensualidad' . ($number ? ' ' . $number : ''),
                $period,
            ])->filter()->implode(' · ');
        }

        if ($snapshot->entity_type === 'credit_free_payment') {
            $creditName = $relations['credit']['name'] ?? null;
            $movementDescription = $relations['movement']['description'] ?? null;
            $paidOn = $payload['paid_on'] ?? null;

            return $creditName
                ? 'Abono libre · ' . $creditName
                : ($movementDescription ?? ('Abono libre' . ($paidOn ? ' del ' . $paidOn : '')));
        }

        return $payload['name']
            ?? $payload['description']
            ?? $payload['title']
            ?? ('Registro #' . $snapshot->entity_id);
    };
    $snapshotAmount = function ($snapshot) {
        $payload = $snapshot->payload ?? [];
        $amount = $payload['total_amount'] ?? $payload['amount'] ?? $payload['amount_applied'] ?? null;

        return is_numeric($amount) ? '$' . number_format((float) $amount, 2) : null;
    };
    $failureStatus = fn ($status) => $status === 'resolved'
        ? ['label' => 'Resuelta', 'class' => 'badge-soft-success']
        : ['label' => 'Abierta', 'class' => 'badge-soft-danger'];
    $backupType = function ($type) {
        return match ($type) {
            'database' => ['label' => 'BD', 'class' => 'badge-soft-primary'],
            'full' => ['label' => 'Completo', 'class' => 'badge-soft-success'],
            'migration' => ['label' => 'Migración', 'class' => 'badge-soft-warning'],
            default => ['label' => $type, 'class' => 'badge-soft-secondary'],
        };
    };
    $backupRows = collect($backups['database'] ?? [])
        ->merge($backups['full'] ?? [])
        ->merge($backups['migration'] ?? [])
        ->sortByDesc('created_at');
    $pendingCount = (int) ($maintenance['pending_count'] ?? 0);
    $section = session('security_section');
    $restoreResult = $section === 'restore' && ! empty($maintenanceResult);
    $initialSection = match (true) {
        $section === 'restore', $errors->hasAny(['confirm_phrase', 'package', 'backup']) => 'restore',
        $section === 'maintenance', ! empty($deploymentResult), ! empty($maintenanceResult),
            $errors->hasAny(['build', 'confirm_build', 'confirm_deploy', 'confirm_backup', 'confirm_clear']) => 'maintenance',
        $section === 'backups', $errors->hasAny(['mode', 'include_env']) => 'backups',
        default => 'overview',
    };
@endphp

@include('finance.partials.flash')

<div class="finance-admin finance-security" data-security-default="security-{{ $initialSection }}">
<header class="admin-heading mb-3">
    <h1 class="h4 mb-0 fw-semibold">Seguridad</h1>
    <span class="admin-role" hidden><i data-lucide="shield-check" aria-hidden="true"></i>Solo propietario</span>
    <p class="security-extra text-muted mb-0" hidden>Consulta la actividad del sistema y administra los respaldos de Finanzas.</p>
</header>
<nav id="security-nav" class="security-nav" aria-label="Secciones de Seguridad" hidden>
    <a href="#security-overview">
        <i data-lucide="files" aria-hidden="true"></i>
        <strong>Consulta</strong>
        <span>Archivos, papelera y fallas</span>
    </a>
    <a href="#security-backups">
        <i data-lucide="database-backup" aria-hidden="true"></i>
        <strong>Respaldos</strong>
        <span>Crear o copiar</span>
    </a>
    <a href="#security-maintenance">
        <i data-lucide="wrench" aria-hidden="true"></i>
        <strong>Mantenimiento</strong>
        <span>{{ $pendingCount ? trans_choice(':count migración pendiente|:count migraciones pendientes', $pendingCount) : 'Sin migraciones pendientes' }}</span>
    </a>
    <a href="#security-restore">
        <i data-lucide="alert-triangle" aria-hidden="true"></i>
        <strong>Restauración</strong>
        <span>Reemplaza toda la base</span>
    </a>
</nav>

<section id="security-backups" class="security-section" aria-label="Crear y copiar respaldos" tabindex="-1">
<div class="security-create d-flex flex-wrap align-items-center gap-2 mb-3">
    <form method="POST" action="{{ route('finance.security.backups.migration') }}">
        @csrf
        <h2 class="security-extra h5" hidden>Migración</h2>
        <p class="security-extra text-muted" hidden>Prepara el SQL para importar los datos en otro equipo.</p>
        <button type="submit" data-ob-action="secondary" class="btn btn-outline-warning">
            <i data-lucide="package-open" class="me-1"></i>Paquete de migración
        </button>
    </form>
    <form method="POST" action="{{ route('finance.security.backups.database') }}">
        @csrf
        <h2 class="security-extra h5" hidden>Base de datos</h2>
        <p class="security-extra text-muted" hidden>Guarda los datos de Finanzas en un archivo ZIP.</p>
        <button type="submit" data-ob-action="primary" class="btn btn-outline-primary">
            <i data-lucide="database-backup" class="me-1"></i>Respaldar base de datos
        </button>
    </form>
    <form method="POST" action="{{ route('finance.security.backups.full') }}" class="d-flex flex-wrap align-items-center gap-2">
        @csrf
        <h2 class="security-extra h5" hidden>Aplicación y datos</h2>
        <p class="security-extra text-muted" hidden>Incluye la base de datos y los archivos de la aplicación.</p>
        <button type="submit" data-ob-action="secondary" class="btn btn-outline-success">
            <i data-lucide="archive" class="me-1"></i>Respaldo completo
        </button>
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" value="1" name="include_env" id="security-include-env">
            <label class="form-check-label" for="security-include-env">Incluir .env</label>
        </div>
    </form>
        </div>

<div class="alert alert-warning">
    <strong>.env contiene credenciales.</strong> Inclúyelo solo si necesitas restaurar el sistema completo.
</div>

<div class="alert alert-info">
    El <strong>paquete de migración</strong> contiene SQL para Laragon o HeidiSQL y excluye el archivo .env.
</div>

<div class="card">
    <div class="card-header">
        <h2 class="h4 card-title mb-0">Respaldo externo</h2>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('finance.security.backups.external') }}" class="row g-3 align-items-end security-external" onsubmit="return confirm('Se copiará el respaldo a la ruta externa configurada. Revisa que el destino sea privado. ¿Continuar?');">
            @csrf
            <div class="col-xl-4 col-md-6">
                <label for="security-external-path" class="form-label">Ruta configurada</label>
                <input type="text" id="security-external-path" class="form-control" value="{{ $externalBackupPath ?: 'No configurada: FINANCE_EXTERNAL_BACKUP_PATH' }}" readonly>
                <div class="form-text">La carpeta debe existir y permitir la escritura.</div>
            </div>
            <div class="col-xl-3 col-md-6">
                <label for="security-external-mode" class="form-label">Acción</label>
                <select name="mode" id="security-external-mode" class="form-select">
                    <option value="copy_latest">Copiar último backup local</option>
                    <option value="database">Generar BD y copiar</option>
                    <option value="full">Generar completo y copiar</option>
                </select>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" name="include_env" id="external-include-env">
                    <label class="form-check-label" for="external-include-env">Incluir .env si es backup completo</label>
                </div>
                <div class="form-text">Si copias el último respaldo, se conserva su contenido original.</div>
            </div>
            <div class="col-xl-2 col-md-6 d-grid">
                <button type="submit" data-ob-action="primary" class="btn btn-outline-success">
                    <i data-lucide="hard-drive-upload" class="me-1"></i>Copiar respaldo
                </button>
            </div>
        </form>
    </div>
</div>
<a class="security-extra security-top" href="#security-nav" hidden>Volver a las secciones <i data-lucide="arrow-up" aria-hidden="true"></i></a>
</section>

<section id="security-maintenance" class="security-section" aria-label="Mantenimiento del sistema" tabindex="-1">
<nav class="security-extra security-links" aria-label="Acciones de mantenimiento" hidden>
    <a href="#security-deploy">Despliegue</a>
    <a href="#security-advisor">Asesor financiero</a>
    <a href="#security-commands">Migraciones y caché</a>
    <a href="#security-build">Archivos de interfaz</a>
</nav>
@if (! empty($maintenanceResult) && ! $restoreResult)
    <h6 class="mb-2">Último resultado de mantenimiento</h6>
    <div class="alert {{ ($maintenanceResult['ok'] ?? false) ? 'alert-success' : 'alert-danger' }}">
        <div class="fw-semibold mb-1">Comando: <code>{{ $maintenanceResult['action'] ?? '-' }}</code> — {{ ($maintenanceResult['ok'] ?? false) ? 'OK' : 'Falló' }}</div>
        <pre class="mb-0 small" style="white-space: pre-wrap;">{{ $maintenanceResult['output'] ?? '' }}</pre>
    </div>
@endif
<div class="card border-warning border-opacity-50">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h4 card-title mb-0"><i data-lucide="wrench" class="me-1"></i>Mantenimiento</h2>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge badge-soft-secondary">APP_ENV: {{ $maintenance['app_env'] ?? '-' }}</span>
            <span class="badge badge-soft-secondary">DB: {{ $maintenance['db_connection'] ?? '-' }}</span>
            <span class="badge {{ ($maintenance['migrations_table_exists'] ?? false) ? 'badge-soft-success' : 'badge-soft-danger' }}">
                Tabla migrations: {{ ($maintenance['migrations_table_exists'] ?? false) ? 'sí' : 'no' }}
            </span>
            @if (($maintenance['pending_count'] ?? 0) > 0)
                <span class="badge badge-soft-warning">{{ $maintenance['pending_count'] }} migración(es) pendiente(s)</span>
                @if ($maintenance['has_destructive_pending'] ?? false)
                    <span class="badge badge-soft-danger">posible pérdida de datos</span>
                @endif
            @else
                <span class="badge badge-soft-success">Sin migraciones pendientes</span>
            @endif
        </div>
    </div>
    <div class="card-body">
        <div id="security-deploy" tabindex="-1" class="border border-primary border-opacity-50 rounded p-3 mb-4">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                    <h5 class="mb-1">
                        <i data-lucide="git-pull-request-arrow" class="me-1"></i>Despliegue desde GitHub
                    </h5>
                    <p class="text-muted small mb-0">
                        Ejecuta el equivalente a <strong>Update from Remote</strong> de cPanel, seguido de limpieza de caché y migraciones.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge {{ ($deployment['configured'] ?? false) ? 'badge-soft-success' : 'badge-soft-warning' }}">
                        cPanel: {{ ($deployment['configured'] ?? false) ? 'configurado' : 'pendiente' }}
                    </span>
                    <span class="badge {{ ($deployment['api_configured'] ?? false) ? 'badge-soft-success' : 'badge-soft-secondary' }}">
                        API agentes: {{ ($deployment['api_configured'] ?? false) ? 'activa' : 'inactiva' }}
                    </span>
                    <span class="badge badge-soft-secondary">Versión local: {{ $deployment['local_version'] ?? config('finance.version') }}</span>
                </div>
            </div>

            <div class="alert alert-info">
                <strong>Flujo protegido:</strong> crea un backup antes de tocar el código, usa únicamente la rama configurada en
                <code>.env</code>, impide dos despliegues simultáneos y nunca acepta comandos o rutas desde el formulario o la API.
            </div>

            @if (! ($deployment['configured'] ?? false))
                <div class="alert alert-warning mb-3">
                    <strong>Falta la configuración única de cPanel.</strong>
                    Agrega estas variables al <code>.env</code> de producción y limpia la caché:
                    <code>{{ implode(', ', $deployment['missing'] ?? []) }}</code>.
                    La guía completa está en <code>docs/api-despliegue.md</code>.
                </div>
            @else
                <dl class="row small mb-3">
                    <dt class="col-md-3">Repositorio</dt>
                    <dd class="col-md-9 mb-1"><code>{{ $deployment['repository_root'] }}</code></dd>
                    <dt class="col-md-3">Rama fija</dt>
                    <dd class="col-md-9 mb-1"><code>{{ $deployment['branch'] }}</code></dd>
                    <dt class="col-md-3">Estado en cPanel</dt>
                    <dd class="col-md-9 mb-1">
                        @if ($deployment['repository_found'] ?? false)
                            <span class="text-success fw-semibold">Verificado</span>
                        @else
                            <span class="text-danger fw-semibold">No disponible</span>
                        @endif
                    </dd>
                    @if (! empty(data_get($deployment, 'repository.commit')))
                        <dt class="col-md-3">Commit instalado</dt>
                        <dd class="col-md-9 mb-1">
                            <code>{{ \Illuminate\Support\Str::limit(data_get($deployment, 'repository.commit'), 12, '') }}</code>
                            {{ data_get($deployment, 'repository.message') }}
                        </dd>
                    @endif
                </dl>

                @if (! empty($deployment['error']))
                    <div class="alert alert-danger">{{ $deployment['error'] }}</div>
                @endif

                <form method="POST" data-branch="{{ $deployment['branch'] }}" action="{{ route('finance.maintenance.deploy') }}"
                      onsubmit="return confirm('Se creará un backup y se actualizará producción desde origin/' + this.dataset.branch + '. ¿Continuar?');">
                    @csrf
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" name="confirm_deploy" id="confirm_deploy" required>
                        <label class="form-check-label" for="confirm_deploy">
                            Confirmo: crear backup, ejecutar Update from Remote, limpiar caché y aplicar migraciones
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary" @disabled(! ($deployment['repository_found'] ?? false))>
                        <i data-lucide="cloud-download" class="me-1"></i>Actualizar producción
                    </button>
                </form>
            @endif

            @if (! ($deployment['api_configured'] ?? false))
                <p class="text-muted small mt-3 mb-0">
                    Para habilitar la API de agentes falta <code>{{ implode(', ', $deployment['api_missing'] ?? []) }}</code>.
                    El secreto nunca se muestra en esta pantalla.
                </p>
            @else
                <p class="text-muted small mt-3 mb-0">
                    API activa en <code>/api/finance/deployment/status</code> y <code>/api/finance/deployment/deploy</code>.
                </p>
            @endif

            @if (! empty($deploymentResult))
                <div class="mt-4">
                    <h6 class="mb-2">Último resultado del despliegue</h6>
                    <div class="alert {{ ($deploymentResult['ok'] ?? false) ? 'alert-success' : 'alert-danger' }}">
                        <div class="fw-semibold">{{ $deploymentResult['message'] ?? 'Sin resultado.' }}</div>
                        @if (! empty($deploymentResult['version']))
                            <div class="small mt-1">Versión instalada: <strong>{{ $deploymentResult['version'] }}</strong></div>
                        @endif
                        @if (! empty($deploymentResult['steps']))
                            <ul class="small mb-0 mt-2">
                                @foreach ($deploymentResult['steps'] as $step)
                                    <li>
                                        <strong>{{ $step['ok'] ? 'OK' : 'Falló' }}</strong>
                                        — <code>{{ $step['name'] }}</code>: {{ $step['detail'] }}
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="alert alert-info">
            <strong>Backup automático antes de migrar.</strong> Al ejecutar migraciones, el sistema crea primero un <em>Paquete de migración</em> en ZIP. Si el respaldo falla, <strong>se detiene la migración</strong>. Guarda también una copia en tu equipo.
        </div>

        <div id="security-advisor" tabindex="-1" class="border border-info border-opacity-50 rounded p-3 mb-4">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                <div>
                    <h5 class="mb-1">
                        <i data-lucide="scan-search" class="me-1"></i>Asesor financiero local
                    </h5>
                    <p class="text-muted small mb-0">
                        Entrega a Codex un snapshot del propietario exclusivamente de lectura.
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <span class="badge {{ ($advisor['configured'] ?? false) ? 'badge-soft-success' : 'badge-soft-warning' }}">
                        API lectura: {{ ($advisor['configured'] ?? false) ? 'activa' : 'pendiente' }}
                    </span>
                    <span class="badge {{ ($advisor['include_descriptions'] ?? false) ? 'badge-soft-info' : 'badge-soft-secondary' }}">
                        Descripciones: {{ ($advisor['include_descriptions'] ?? false) ? 'incluidas' : 'ocultas' }}
                    </span>
                </div>
            </div>

            <div class="alert alert-info mb-3">
                No acepta escrituras ni selección de usuario. Consulta saldos, pagos, créditos, tendencias y movimientos
                únicamente del correo definido en <code>FINANCE_OWNER_EMAIL</code>.
            </div>

            @if (! ($advisor['configured'] ?? false))
                <p class="mb-0">
                    Falta <code>{{ implode(', ', $advisor['missing'] ?? []) }}</code>. Configúralo en el <code>.env</code>
                    y limpia la caché. Guía: <code>docs/api-asesor-financiero.md</code>.
                </p>
            @else
                <dl class="row small mb-0">
                    <dt class="col-md-3">Endpoint</dt>
                    <dd class="col-md-9 mb-1"><code>{{ $advisor['endpoint'] }}</code></dd>
                    <dt class="col-md-3">Ventana histórica</dt>
                    <dd class="col-md-9 mb-1">{{ $advisor['history_days'] }} días</dd>
                    <dt class="col-md-3">Proyección</dt>
                    <dd class="col-md-9 mb-1">{{ $advisor['horizon_days'] }} días</dd>
                    <dt class="col-md-3">Movimientos recientes</dt>
                    <dd class="col-md-9 mb-0">Máximo {{ $advisor['transaction_limit'] }}</dd>
                </dl>
            @endif
        </div>

        <div id="security-commands" tabindex="-1">
        @if (($maintenance['pending_count'] ?? 0) > 0)
            <div class="alert alert-warning">
                <strong>Hay {{ $maintenance['pending_count'] }} migración(es) pendiente(s).</strong> Revísalas y ejecútalas con el botón de abajo (se crea un backup automático antes).
                <ul class="mb-0 mt-2">
                    @foreach ($maintenance['pending'] as $pendingMigration)
                        <li>
                            <code>{{ $pendingMigration['name'] }}</code>
                            @if ($pendingMigration['destructive'])
                                <span class="badge badge-soft-danger ms-1">posible pérdida de datos</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
            @if ($maintenance['has_destructive_pending'] ?? false)
                <div class="alert alert-danger">
                    <i data-lucide="alert-triangle" class="me-1"></i>
                    <strong>Aviso:</strong> una o más migraciones pendientes contienen operaciones que <strong>podrían borrar datos</strong> (eliminar tablas/columnas, TRUNCATE o DELETE). Se hará un backup automático antes, pero revisa bien antes de ejecutar.
                </div>
            @endif
        @endif

        <h6 class="mb-2">Estado de migraciones (migrate:status)</h6>
        <pre tabindex="0" aria-label="Estado de migraciones" class="bg-body-tertiary p-3 rounded small mb-3" style="max-height: 260px; overflow:auto;">{{ $maintenance['status_output'] ?? 'Sin información.' }}</pre>

        <div class="row g-3 security-commands">
            <div class="col-lg-6">
                <form method="POST" action="{{ route('finance.maintenance.run-migrations') }}" class="border rounded p-3 h-100"
                      onsubmit="return confirm('Se creará un backup automático y luego se ejecutarán las migraciones pendientes. ¿Continuar?');">
                    @csrf
                    <h6 class="mb-1">Ejecutar migraciones pendientes</h6>
                    <p class="text-muted small mb-2">Equivale a <code>php artisan migrate --force</code>. Crea un backup automático y luego aplica solo las pendientes.</p>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" name="confirm_backup" id="confirm_backup" required>
                        <label class="form-check-label" for="confirm_backup">
                            Confirmo: crear backup automático y ejecutar las migraciones pendientes
                        </label>
                    </div>
                    <button type="submit" data-ob-action="primary" class="btn btn-warning">
                        <i data-lucide="database" class="me-1"></i>Ejecutar migraciones
                    </button>
                </form>
            </div>
            <div class="col-lg-6">
                <form method="POST" action="{{ route('finance.maintenance.clear-cache') }}" class="border rounded p-3 h-100"
                      onsubmit="return confirm('¿Limpiar caché de configuración, rutas y vistas?');">
                    @csrf
                    <h6 class="mb-1">Limpiar caché</h6>
                    <p class="text-muted small mb-2">Equivale a <code>php artisan optimize:clear</code>. No toca datos.</p>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" name="confirm_clear" id="confirm_clear" required>
                        <label class="form-check-label" for="confirm_clear">
                            Confirmo limpiar la caché
                        </label>
                    </div>
                    <button type="submit" class="btn btn-outline-primary">
                        <i data-lucide="eraser" class="me-1"></i>Limpiar caché
                    </button>
                </form>
            </div>
            <div class="col-lg-6">
                <form method="POST" action="{{ route('finance.maintenance.optimize') }}" class="border rounded p-3 h-100"
                      onsubmit="return confirm('Se cachearán configuración, rutas y vistas para acelerar la app. ¿Continuar?');">
                    @csrf
                    <h6 class="mb-1">Optimizar para producción</h6>
                    <p class="text-muted small mb-2">
                        Equivale a <code>php artisan optimize</code> (cachea config, rutas y vistas). En hosting compartido acelera cada pantalla.
                        <strong>Vuelve a ejecutarlo después de cada <code>git pull</code> o cambio en <code>.env</code></strong> (si no, no verás los cambios).
                    </p>
                    <button type="submit" data-ob-action="secondary" class="btn btn-outline-success">
                        <i data-lucide="rocket" class="me-1"></i>Optimizar
                    </button>
                </form>
            </div>
        </div>
        </div>
    </div>
</div>

<div id="security-build" tabindex="-1" class="card border-info border-opacity-50">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h2 class="h4 card-title mb-0"><i data-lucide="upload-cloud" class="me-1"></i>Actualizar assets / public build</h2>
        <div class="d-flex flex-wrap gap-2">
            <span class="badge {{ ($buildDeploy['zip_supported'] ?? false) ? 'badge-soft-success' : 'badge-soft-danger' }}">
                ZipArchive: {{ ($buildDeploy['zip_supported'] ?? false) ? 'disponible' : 'no disponible' }}
            </span>
            <span class="badge {{ ($buildDeploy['exists'] ?? false) ? 'badge-soft-success' : 'badge-soft-warning' }}">
                public/build: {{ ($buildDeploy['exists'] ?? false) ? 'montado' : 'sin manifest' }}
            </span>
            @if ($buildDeploy['exists'] ?? false)
                <span class="badge badge-soft-secondary">manifest: {{ $dateTime($buildDeploy['manifest_updated_at'] ?? null) }}</span>
                <span class="badge badge-soft-secondary">tamaño: {{ $bytes($buildDeploy['size'] ?? 0) }}</span>
            @endif
        </div>
    </div>
    <div class="card-body">
        <div class="alert alert-info mb-3">
            <i data-lucide="info" class="me-1"></i>
            <strong>Este proceso no toca la base de datos.</strong> Solo reemplaza <code>public/build</code> con el ZIP que generaste localmente con <code>npm run build</code>. No compila en el servidor ni ejecuta npm. Tras montar, limpia la caché con <code>optimize:clear</code>.
        </div>

        @unless ($buildDeploy['zip_supported'] ?? false)
            <div class="alert alert-danger">
                <i data-lucide="alert-triangle" class="me-1"></i>
                <strong>ZipArchive no está disponible</strong> en este servidor (extensión PHP <code>zip</code>). No se puede montar el build desde aquí hasta habilitarla.
            </div>
        @endunless

        <form method="POST" action="{{ route('finance.build.upload') }}" enctype="multipart/form-data"
              class="border rounded p-3 mb-3"
              onsubmit="return confirm('Se respaldará el build actual y se montará el nuevo public/build. ¿Continuar?');">
            @csrf
            <h6 class="mb-2">Subir y montar build</h6>
            <div class="row g-2 align-items-end">
                <div class="col-lg-6">
                    <label for="security-build-zip" class="form-label">Archivo build.zip (generado con npm run build)</label>
                    <input type="file" name="build" accept=".zip" id="security-build-zip" class="form-control" required @disabled(! ($buildDeploy['zip_supported'] ?? false))>
                    <div class="form-text">Acepta el ZIP con <code>manifest.json</code> en la raíz o dentro de <code>build/</code>.</div>
                </div>
                <div class="col-lg-6">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" value="1" name="confirm_build" id="confirm_build" required>
                        <label class="form-check-label" for="confirm_build">
                            Confirmo que este ZIP viene de <code>npm run build</code> local y contiene <code>manifest.json</code>
                        </label>
                    </div>
                    <button type="submit" data-ob-action="primary" class="btn btn-info" @disabled(! ($buildDeploy['zip_supported'] ?? false))>
                        <i data-lucide="upload" class="me-1"></i>Subir y montar build
                    </button>
                </div>
            </div>
        </form>

        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-2">
            <h6 class="mb-0">Respaldos del build</h6>
            @if (! empty($buildDeploy['backups'] ?? []))
                <span class="text-muted small">
                    Último respaldo: <code>{{ $buildDeploy['backups'][0]['name'] }}</code>
                    ({{ $bytes($buildDeploy['backups'][0]['size'] ?? 0) }}, {{ $dateTime($buildDeploy['backups'][0]['created_at'] ?? null) }})
                </span>
            @endif
        </div>

        @if (empty($buildDeploy['backups'] ?? []))
            <p class="text-muted small mb-0">Aún no hay respaldos de build. Se crea uno automáticamente al montar un build nuevo.</p>
        @else
            <div class="row g-2 align-items-end">
                <div class="col-lg-6">
                    <form method="POST" action="{{ route('finance.build.rollback') }}" class="row g-2 align-items-end"
                          onsubmit="return confirm('Se restaurará el build seleccionado como public/build. ¿Continuar?');">
                        @csrf
                        <div class="col-12 col-md-8">
                            <label for="security-build-backup" class="form-label">Restaurar build anterior</label>
                            <select name="backup" id="security-build-backup" class="form-select">
                                @foreach ($buildDeploy['backups'] as $index => $backup)
                                    <option value="{{ $backup['name'] }}">
                                        {{ $backup['name'] }} — {{ $bytes($backup['size'] ?? 0) }}{{ $index === 0 ? ' (más reciente)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-4 d-grid">
                            <button type="submit" data-ob-action="secondary" class="btn btn-outline-warning">
                                <i data-lucide="history" class="me-1"></i>Rollback
                            </button>
                        </div>
                    </form>
                </div>
                <div class="col-lg-6 d-grid">
                    <form method="POST" action="{{ route('finance.build.cleanup') }}"
                          onsubmit="return confirm('Se borrarán los respaldos antiguos dejando solo el más reciente. ¿Continuar?');">
                        @csrf
                        <div class="form-label">Limpieza</div>
                        <button type="submit" class="btn btn-outline-secondary">
                            <i data-lucide="trash-2" class="me-1"></i>Limpiar respaldos antiguos de build
                        </button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</div>
<a class="security-extra security-top" href="#security-nav" hidden>Volver a las secciones <i data-lucide="arrow-up" aria-hidden="true"></i></a>
</section>

<section id="security-restore" class="security-section" aria-label="Restaurar la base de datos completa" tabindex="-1">
@if ($restoreResult)
    <div id="security-restore-result" class="alert {{ ($maintenanceResult['ok'] ?? false) ? 'alert-success' : 'alert-danger' }}" role="status">
        <strong>{{ ($maintenanceResult['ok'] ?? false) ? 'Restauración completada' : 'Falló la restauración' }}</strong>
        <div class="small mb-1">{{ $maintenanceResult['action'] }}</div>
        <pre class="mb-0 small" style="white-space: pre-wrap;">{{ $maintenanceResult['output'] ?? '' }}</pre>
    </div>
@endif
<div class="card border-danger">
    <div class="card-header">
        <h2 class="h4 card-title mb-0 text-danger"><i data-lucide="alert-triangle" class="me-1"></i>Restaurar (reemplaza TODA la base)</h2>
    </div>
    <div class="card-body">
        <div id="security-restore-warning" class="alert alert-danger">
            <strong>Se sustituirán los datos actuales de todos los usuarios.</strong> Se crea un respaldo automático antes de restaurar. Si ese respaldo falla, la operación se detiene. Escribe <code>RESTAURAR</code> solo si verificaste el archivo y quieres reemplazar toda la base.
        </div>

        <a class="security-extra security-trash-link" href="#security-trash" hidden>Para recuperar un solo registro, abre la papelera.</a>
        <form id="security-restore-saved" aria-describedby="security-restore-warning" method="POST" action="{{ route('finance.security.restore.backup') }}" class="row g-2 align-items-end mb-3"
              onsubmit="return confirm('Esto BORRA tus datos actuales y los reemplaza por el respaldo elegido. ¿Continuar?\n\n' + this.elements.backup.selectedOptions[0].text.trim());">
            @csrf
            <div class="col-lg-5">
                <label for="security-backup" class="form-label">Restaurar un respaldo guardado</label>
                <select name="backup" id="security-backup" class="form-select" required>
                    <option value="">Selecciona un respaldo…</option>
                    @foreach (($backups['migration'] ?? []) as $item)
                        <option value="migration::{{ $item['name'] }}">Migración — {{ $item['name'] }}</option>
                    @endforeach
                    @foreach (($backups['database'] ?? []) as $item)
                        <option value="database::{{ $item['name'] }}">BD — {{ $item['name'] }}</option>
                    @endforeach
                </select>
                <output class="security-extra form-text" for="security-backup" hidden></output>
            </div>
            <div class="col-lg-4">
                <label for="security-saved-phrase" class="form-label">Escribe RESTAURAR</label>
                <input type="text" name="confirm_phrase" id="security-saved-phrase" class="form-control" placeholder="RESTAURAR" autocomplete="off" required>
            </div>
            <div class="col-lg-3 d-grid">
                <button type="submit" class="btn btn-danger">
                    <i data-lucide="history" class="me-1"></i>Restaurar guardado
                </button>
                <button type="reset" class="btn btn-outline-secondary security-extra" hidden>Cancelar</button>
            </div>
        </form>

        <hr>

        <form id="security-restore-upload" aria-describedby="security-restore-warning" method="POST" action="{{ route('finance.security.restore.upload') }}" enctype="multipart/form-data" class="row g-2 align-items-end"
              onsubmit="return confirm('Esto BORRA tus datos actuales y los reemplaza por el archivo subido. ¿Continuar?\n\n' + this.elements.package.files[0].name);">
            @csrf
            <div class="col-lg-5">
                <label for="security-package" class="form-label">Restaurar desde archivo (.zip de respaldo)</label>
                <input type="file" name="package" accept=".zip" id="security-package" class="form-control" required>
                <div class="form-text">Archivo ZIP de hasta 50 MB.</div>
            </div>
            <div class="col-lg-4">
                <label for="security-upload-phrase" class="form-label">Escribe RESTAURAR</label>
                <input type="text" name="confirm_phrase" id="security-upload-phrase" class="form-control" placeholder="RESTAURAR" autocomplete="off" required>
            </div>
            <div class="col-lg-3 d-grid">
                <button type="submit" class="btn btn-outline-danger">
                    <i data-lucide="upload" class="me-1"></i>Subir y restaurar
                </button>
                <button type="reset" class="btn btn-outline-secondary security-extra" hidden>Cancelar</button>
            </div>
        </form>
    </div>
</div>
<a class="security-extra security-top" href="#security-nav" hidden>Volver a las secciones <i data-lucide="arrow-up" aria-hidden="true"></i></a>
</section>

<section id="security-overview" class="security-section" aria-label="Consulta de archivos, registros y fallas" tabindex="-1">
<nav class="security-extra security-links" aria-label="Consultas de Seguridad" hidden>
    <a href="#security-archives">Respaldos ({{ $backupRows->count() }})</a>
    <a href="#security-exports">Exportaciones ({{ count($exports) }})</a>
    <a href="#security-trash">Papelera ({{ count($snapshots) }})</a>
    <a href="#security-failures">Fallas ({{ count($failures) }})</a>
</nav>
<div class="row g-3 security-records">
    <div class="col-xl-6">
        <div id="security-archives" tabindex="-1" class="card h-100">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Respaldos generados</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table aria-label="Respaldos guardados" class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Archivo</th>
                                <th>Tamaño</th>
                                <th>Fecha</th>
                                <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($backupRows as $backup)
                                @php
                                    $type = $backupType($backup['type']);
                                @endphp
                                <tr>
                                    <td data-label="Tipo">
                                        <span class="badge {{ $type['class'] }}">
                                            {{ $type['label'] }}
                                        </span>
                                    </td>
                                    <td data-label="Archivo">{{ $backup['name'] }}</td>
                                    <td data-label="Tamaño">{{ $bytes($backup['size'] ?? 0) }}</td>
                                    <td data-label="Fecha">{{ $dateTime($backup['created_at'] ?? null) }}</td>
                                    <td data-label="Acciones" class="text-end">
                                        <div class="d-inline-flex flex-wrap align-items-center gap-2">
                                            <a href="{{ route('finance.security.backups.download', ['type' => $backup['type'], 'filename' => $backup['name']]) }}" class="btn btn-sm btn-outline-primary" aria-label="Descargar {{ $backup['name'] }}" title="Descargar">
                                                <i data-lucide="download"></i>
                                                <span class="security-extra" hidden>Descargar</span>
                                            </a>
                                            @if (in_array($backup['type'], ['migration', 'database'], true))
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-security-choose="{{ $backup['type'] }}::{{ $backup['name'] }}" aria-label="Elegir {{ $backup['name'] }} para restaurar" hidden>
                                                    Elegir para restaurar
                                                </button>
                                                <form method="POST" action="{{ route('finance.security.restore.backup') }}" class="d-inline security-quick-restore" onsubmit="return financeConfirmRestore(this);">
                                                    @csrf
                                                    <input type="hidden" name="backup" value="{{ $backup['type'] }}::{{ $backup['name'] }}">
                                                    <input type="hidden" name="confirm_phrase" value="">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Restaurar {{ $backup['name'] }} y reemplazar toda la base" title="Restaurar este respaldo (reemplaza toda la base)">
                                                        <i data-lucide="history"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Sin respaldos generados</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-6">
        <div id="security-exports" tabindex="-1" class="card h-100">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Exportaciones Excel y CSV</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table aria-label="Exportaciones" class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Archivo</th>
                                <th>Tamaño</th>
                                <th>Fecha</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($exports as $export)
                                <tr>
                                    <td data-label="Archivo">{{ $export['name'] }}</td>
                                    <td data-label="Tamaño">{{ $bytes($export['size'] ?? 0) }}</td>
                                    <td data-label="Fecha">{{ $dateTime($export['created_at'] ?? null) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">Sin exportaciones generadas</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div id="security-trash" tabindex="-1" class="card h-100">
            <div class="card-header">
                <h2 class="h4 card-title mb-1">Papelera de borrados</h2>
                <p class="text-muted small mb-0">Puedes restaurar registros durante {{ $snapshotRecoveryDays }} días. El deshacer inmediato sigue disponible por 2 minutos. Las categorías desactivadas se reactivan sin perder cambios posteriores.</p>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table aria-label="Papelera de borrados" class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Tipo</th>
                                <th>Registro</th>
                                <th>Eliminado</th>
                                <th>Estado</th>
                                <th>Recuperable hasta</th>
                                <th class="text-end">Acción</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($snapshots as $snapshot)
                                @php
                                    $status = $snapshotStatus($snapshot);
                                    $recoveryUntil = $snapshotRecoveryUntil($snapshot);
                                @endphp
                                <tr>
                                    <td data-label="Tipo">{{ $snapshotType($snapshot->entity_type) }}</td>
                                    <td data-label="Registro">
                                        <div class="fw-semibold">{{ $snapshotLabel($snapshot) }}</div>
                                        <div class="text-muted small">#{{ $snapshot->entity_id }}@if ($snapshotAmount($snapshot)) · {{ $snapshotAmount($snapshot) }}@endif</div>
                                    </td>
                                    <td data-label="Eliminado">{{ $dateTime($snapshot->created_at) }}</td>
                                    <td data-label="Estado"><span class="badge {{ $status['class'] }}">{{ $status['label'] }}</span></td>
                                    <td data-label="Recuperable hasta">{{ $dateTime($recoveryUntil) }}</td>
                                    <td data-label="Acción" class="text-end">
                                        @if ($status['recoverable'])
                                            <form method="POST" action="{{ route('finance.security.snapshots.restore', $snapshot->id) }}" onsubmit="return confirm('Se restaurará este registro y sus relaciones guardadas. ¿Continuar?');">
                                                @csrf
                                                <button type="submit" aria-label="Recuperar {{ $snapshotLabel($snapshot) }}" class="btn btn-sm btn-outline-primary">
                                                    <i data-lucide="history" class="me-1"></i>Restaurar
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">Sin borrados recientes</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div id="security-failures" tabindex="-1" class="card h-100">
            <div class="card-header">
                <h2 class="h4 card-title mb-0">Fallas financieras</h2>
            </div>
            <div class="card-body border-bottom">
                <form method="GET" action="{{ route('finance.security.index') }}" class="security-filters row g-2 align-items-end">
                    <div class="col-md-3">
                        <label for="security-module" class="form-label">Módulo</label>
                        <select name="module" id="security-module" class="form-select">
                            <option value="">Todos</option>
                            @foreach ($failureModules as $module)
                                <option value="{{ $module }}" @selected(($filters['module'] ?? '') === $module)>{{ $module }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="security-status" class="form-label">Estado</label>
                        <select name="status" id="security-status" class="form-select">
                            <option value="">Todos</option>
                            <option value="open" @selected(($filters['status'] ?? '') === 'open')>Abierta</option>
                            <option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>Resuelta</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="security-from" class="form-label">Desde</label>
                        <input type="date" name="date_from" id="security-from" class="form-control" value="{{ $filters['date_from'] ?? '' }}">
                    </div>
                    <div class="col-md-3">
                        <label for="security-to" class="form-label">Hasta</label>
                        <input type="date" name="date_to" id="security-to" class="form-control" value="{{ $filters['date_to'] ?? '' }}">
                    </div>
                    <div class="col-md-1 d-flex justify-content-end">
                        <button data-ob-action="primary" class="btn btn-outline-primary" type="submit" aria-label="Filtrar fallas">
                            <i data-lucide="filter"></i>
                            <span class="security-extra" hidden>Filtrar</span>
                        </button>
                    </div>
                </form>
                <p class="security-extra text-muted small mt-2 mb-0" hidden>Se muestran hasta 50 fallas con los filtros elegidos.</p>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table aria-label="Fallas financieras" class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Módulo</th>
                                <th>Acción</th>
                                <th>Mensaje</th>
                                <th>Estado</th>
                                <th class="text-end"><span class="visually-hidden">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($failures as $failure)
                                @php
                                    $status = $failureStatus($failure->status);
                                @endphp
                                <tr>
                                    <td data-label="Fecha">{{ $dateTime($failure->occurred_at) }}</td>
                                    <td data-label="Módulo">{{ $failure->module }}</td>
                                    <td data-label="Acción">{{ $failure->action }}</td>
                                    <td data-label="Mensaje" style="min-width: 260px;">
                                        {{ $failure->message }}
                                        @if (! empty($failure->context))
                                            <details class="small mt-1"><summary>Detalles</summary>{{ json_encode($failure->context, JSON_UNESCAPED_SLASHES) }}</details>
                                        @endif
                                    </td>
                                    <td data-label="Estado"><span class="badge {{ $status['class'] }}">{{ $status['label'] }}</span></td>
                                    <td data-label="Resolver" class="text-end">
                                        @if ($failure->status !== 'resolved')
                                            <form method="POST" action="{{ route('finance.security.failures.resolve', $failure) }}">
                                                @csrf
                                                <button type="submit" data-ob-action="secondary" class="btn btn-sm btn-success" aria-label="Marcar como resuelta la falla {{ $failure->id }}" title="Marcar resuelta">
                                                    <i data-lucide="check"></i>
                                                    <span class="security-extra" hidden>Marcar resuelta</span>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">Sin fallas registradas</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<a class="security-extra security-top" href="#security-nav" hidden>Volver a las secciones <i data-lucide="arrow-up" aria-hidden="true"></i></a>
</section>
</div>
@endsection

@section('scripts')
<script>
    window.financeConfirmRestore = function (form) {
        var phrase = window.prompt('CUIDADO: esto BORRA tus datos actuales y los reemplaza por este respaldo. Es irreversible (se crea un backup automático antes).\n\nEscribe RESTAURAR para confirmar:');

        if (phrase === null) {
            return false;
        }

        var input = form.querySelector('input[name="confirm_phrase"]');
        if (input) {
            input.value = phrase;
        }

        return true;
    };
</script>
@endsection
