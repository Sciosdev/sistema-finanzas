<?php

use App\Models\Finance\SystemFailure;
use App\Models\User;
use App\Services\Finance\FinanceAdvisorSnapshotService;
use App\Services\Finance\FinanceBackupService;
use App\Services\Finance\FinanceBuildDeployService;
use App\Services\Finance\FinanceCsvExportService;
use App\Services\Finance\FinanceDeletionSnapshotService;
use App\Services\Finance\FinanceDeploymentService;
use App\Services\Finance\FinanceHealthCheckService;
use App\Services\Finance\FinanceMaintenanceService;
use App\Services\Finance\FinanceRestoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    $this->owner = makeFinanceOwner(User::factory()->create(['email' => 'titular@example.test']));
    $this->member = User::factory()->create(['email' => 'secundario@example.test']);
});

it('rejects direct admin and export requests before invoking services', function (bool $guest) {
    // Ninguna solicitud de esta matriz debe llegar a los servicios, ni siquiera si cambia un middleware.
    foreach ([
        FinanceBackupService::class, FinanceBuildDeployService::class, FinanceDeploymentService::class,
        FinanceRestoreService::class, FinanceMaintenanceService::class, FinanceHealthCheckService::class,
        FinanceDeletionSnapshotService::class, FinanceCsvExportService::class, FinanceAdvisorSnapshotService::class,
    ] as $service) {
        $this->mock($service);
    }

    $failure = SystemFailure::create([
        'user_id' => $this->owner->id, 'module' => 'prueba', 'action' => 'consulta',
        'message' => 'Registro de prueba', 'status' => 'open', 'occurred_at' => now(),
    ]);
    if ($guest) {
        $this->get(route('finance.operations.index'))->assertRedirect(route('login'));
    } else {
        $this->actingAs($this->member);
    }

    $requests = [
        'GET' => [
            'security.index' => [], 'users.index' => [], 'health.index' => [],
            'security.backups.download' => ['type' => 'database', 'filename' => 'ejemplo.zip'],
            'movements.export' => ['format' => 'xlsx'], 'reports.export' => ['format' => 'csv'],
        ],
        'POST' => [
            'users.store' => [], 'security.undo-delete' => ['token' => 'ejemplo'],
            'security.snapshots.restore' => ['snapshot' => 1],
            'security.backups.database' => [], 'security.backups.full' => [],
            'security.backups.migration' => [], 'security.backups.external' => [],
            'security.failures.resolve' => ['failure' => $failure],
            'maintenance.deploy' => [], 'maintenance.run-migrations' => [],
            'maintenance.clear-cache' => [], 'maintenance.optimize' => [],
            'security.restore.backup' => [], 'security.restore.upload' => [],
            'build.upload' => [], 'build.rollback' => [], 'build.cleanup' => [],
        ],
    ];
    foreach ($requests as $method => $routes) {
        foreach ($routes as $name => $params) {
            $response = $this->call($method, route('finance.'.$name, $params));
            if ($guest) {
                $response->assertRedirect(route('login'));
            } else {
                $response->assertForbidden();
            }
        }
    }

    expect($failure->refresh()->status)->toBe('open');
    $this->assertDatabaseCount('users', 2);
})->with(['guest' => [true], 'member' => [false]]);

it('shows shared operation tools but filters administrative notices and links by role', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $session = [
        'success' => 'Operación de ejemplo',
        'undo_delete' => ['token' => 'deshacer-ejemplo', 'label' => 'Recuperar ejemplo'],
        'backup_download' => ['type' => 'database', 'name' => 'respaldo-ejemplo.zip'],
    ];
    $links = [
        route('finance.users.index'), route('finance.health.index'), route('finance.security.index'),
        route('finance.security.undo-delete', 'deshacer-ejemplo'),
        route('finance.security.backups.download', ['type' => 'database', 'filename' => 'respaldo-ejemplo.zip']),
    ];

    foreach ([$this->owner, $this->member] as $actor) {
        $page = $this->actingAs($actor)->withSession($session)->get(route('finance.operations.index'))
            ->assertOk()->assertSee('Operación de ejemplo')
            ->assertSee('id="financeNotificationPermission"', false)
            ->assertSee('id="financeNotificationTest"', false)
            ->assertSee(route('finance.reminders.index'));
        foreach ($links as $url) {
            if ($actor->is($this->owner)) {
                $page->assertSee($url);
            } else {
                $page->assertDontSee($url);
            }
        }
    }
})->with([false, true]);

it('preserves all health states and escapes diagnostic details across appearances', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $checks = collect(['ok', 'warning', 'fail', 'ok'])->map(fn ($status, $i) => [
        'status' => $status,
        'name' => 'Revisión '.$i,
        'message' => 'Resultado '.$i,
        'detail' => '<detalle-'.$i.'>',
    ]);
    $this->mock(FinanceHealthCheckService::class)->shouldReceive('run')->once()->andReturn($checks);
    $page = $this->actingAs($this->owner)->get(route('finance.health.index'))
        ->assertOk()
        ->assertViewHas('summary', ['ok' => 2, 'warning' => 1, 'fail' => 1, 'total' => 4]);

    foreach ($checks as $check) {
        $page->assertSee($check['name'])->assertSee($check['message'])
            ->assertSee($check['detail'])->assertDontSee($check['detail'], false);
    }
})->with([false, true]);

it('requires confirmation and replaces a simulated maintenance error with the retry result', function () {
    $this->actingAs($this->owner);
    $screen = route('finance.security.index');
    $action = route('finance.maintenance.clear-cache');
    $failed = ['ok' => false, 'action' => 'optimize:clear', 'output' => 'Falla de ejemplo'];
    $success = ['ok' => true, 'action' => 'optimize:clear', 'output' => 'Recuperación de ejemplo'];
    $maintenance = $this->mock(FinanceMaintenanceService::class);
    $maintenance->shouldReceive('clearOptimizationCache')->twice()->andReturn($failed, $success);
    $maintenance->shouldReceive('status')->andReturn([]);
    $this->mock(FinanceBackupService::class)->shouldReceive('listBackups')->andReturn([]);
    foreach ([FinanceBuildDeployService::class, FinanceDeploymentService::class, FinanceAdvisorSnapshotService::class] as $service) {
        $this->mock($service)->shouldReceive('status')->andReturn([]);
    }

    // La consulta de exportaciones de Seguridad lee storage_path directamente.
    $original = storage_path();
    app()->useStoragePath(Storage::fake('finance-admin')->path(''));
    try {
        $this->from($screen)->post($action)->assertRedirect($screen)
            ->assertSessionHasErrors('confirm_clear')->assertSessionMissing('maintenance_result');
        $this->assertDatabaseCount('finance_system_failures', 0);
        foreach ([$failed, $success] as $result) {
            $this->post($action, ['confirm_clear' => '1'])->assertRedirect($screen)
                ->assertSessionHas($result['ok'] ? 'success' : 'error')
                ->assertSessionHas('maintenance_result', $result);
            $this->get($screen)->assertOk()->assertViewHas('maintenanceResult', $result)
                ->assertSee($result['output']);
        }
        $this->get($screen)->assertViewHas('maintenanceResult', null)->assertDontSee($success['output']);
    } finally {
        app()->useStoragePath($original);
    }
    $failure = SystemFailure::sole();
    expect($failure->user_id)->toBe($this->owner->id)
        ->and($failure->action)->toBe('optimize:clear')
        ->and($failure->status)->toBe('open');
});

it('restores only a confirmed private upload after a successful pre-backup and removes temporary files', function () {
    $disk = Storage::fake('local');
    $other = Storage::fake('other-test-disk');
    config()->set('filesystems.default', 'other-test-disk');
    $this->actingAs($this->owner);
    $screen = route('finance.security.index');
    $action = route('finance.security.restore.upload');
    $file = fn () => UploadedFile::fake()->createWithContent('ejemplo.zip', 'Contenido de prueba');
    $backup = ['ok' => true, 'name' => 'previo.zip', 'type' => 'migration', 'size' => 18];
    $this->mock(FinanceBackupService::class)->shouldReceive('createMigrationPackage')->twice()
        ->andReturn(['ok' => false, 'message' => 'Respaldo no disponible'], $backup);
    $this->mock(FinanceRestoreService::class)->shouldReceive('restoreFromZip')->once()
        ->andReturnUsing(function (string $path) use ($disk) {
            expect($disk->allFiles())->toHaveCount(1);
            expect($path)->toBe($disk->path($disk->allFiles()[0]))
                ->and(file_get_contents($path))->toBe('Contenido de prueba');

            return ['ok' => true, 'message' => 'Restauración simulada'];
        });

    $this->from($screen)->post($action, ['confirm_phrase' => 'restaurar', 'package' => $file()])
        ->assertRedirect($screen)->assertSessionHasErrors('confirm_phrase');
    expect($disk->allFiles())->toBeEmpty();
    $this->post($action, ['confirm_phrase' => 'RESTAURAR', 'package' => $file()])
        ->assertRedirect($screen)->assertSessionHas('error')->assertSessionMissing('backup_download');
    expect($disk->allFiles())->toBeEmpty();
    $this->post($action, ['confirm_phrase' => 'RESTAURAR', 'package' => $file()])
        ->assertRedirect($screen)->assertSessionHas('success')
        ->assertSessionHas('maintenance_result.output', 'Restauración simulada')
        ->assertSessionHas('backup_download.name', 'previo.zip');
    expect($disk->allFiles())->toBeEmpty()->and($other->allFiles())->toBeEmpty();
    expect(SystemFailure::sole()->action)->toBe('auto-backup');
});

it('keeps build uploads on the private disk and removes the temporary file on a simulated failure', function () {
    $disk = Storage::fake('local');
    $other = Storage::fake('other-test-disk');
    config()->set('filesystems.default', 'other-test-disk');
    $this->mock(FinanceBuildDeployService::class)->shouldReceive('deployFromZip')->once()
        ->andReturnUsing(function (string $path) use ($disk) {
            expect($disk->allFiles())->toHaveCount(1);
            expect($path)->toBe($disk->path($disk->allFiles()[0]))
                ->and(file_get_contents($path))->toBe('Recursos de ejemplo');

            return ['ok' => false, 'message' => 'Falta el manifiesto de ejemplo'];
        });

    $screen = route('finance.security.index');
    $this->actingAs($this->owner)->from($screen)->post(route('finance.build.upload'), [
        'confirm_build' => '1',
        'build' => UploadedFile::fake()->createWithContent('ejemplo.zip', 'Recursos de ejemplo'),
    ])->assertRedirect($screen)->assertSessionHas('error', 'Falta el manifiesto de ejemplo')
        ->assertSessionHas('security_section', 'maintenance')
        ->assertSessionMissing('maintenance_result');
    expect($disk->allFiles())->toBeEmpty()->and($other->allFiles())->toBeEmpty();
    $this->assertDatabaseHas('finance_system_failures', [
        'module' => 'build', 'action' => 'deploy', 'user_id' => $this->owner->id, 'status' => 'open',
    ]);
});
