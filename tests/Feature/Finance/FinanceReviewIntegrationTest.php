<?php

use App\Models\Finance\Category;
use App\Models\Finance\Movement;
use App\Models\User;
use App\Services\Finance\FinanceCatalogService;
use App\Services\Finance\FinanceCsvExportService;
use App\Services\Finance\FinancePendingResolutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2027, 3, 4)->setTime(12, 0));
    $this->actor = User::factory()->create();
    app(FinanceCatalogService::class)->ensureForUser($this->actor);
    $this->actingAs($this->actor);
});

function reviewExpense(User $actor, string $date, string $name, string $amount, ?Category $category = null): Movement
{
    return Movement::create([
        'user_id' => $actor->id, 'happened_on' => $date, 'description' => $name,
        'movement_type' => 'expense', 'amount' => $amount, 'category_id' => $category?->id, 'source' => 'manual',
    ]);
}

it('keeps report totals, filtered concepts, period rows and charts across appearances at month and year end', function () {
    $food = Category::where('user_id', $this->actor->id)->where('name', 'Comida')->sole();
    reviewExpense($this->actor, '2027-02-01', 'Compra sin clasificar', '12.25');
    reviewExpense($this->actor, '2027-02-28', 'Comida de cierre', '37.85', $food);
    reviewExpense($this->actor, '2027-03-01', 'Otro mes', '80.00', $food);
    reviewExpense($this->actor, '2027-12-31', 'Cierre anual', '1.15');
    reviewExpense(User::factory()->create(), '2027-02-02', 'Compra ajena', '900.00');
    $url = route('finance.reports.index', ['month' => '2027-02', 'year' => 2027, 'category_id' => $food->id]);

    config()->set('finance.orbita_enabled', false);
    $classic = $this->get($url)->assertOk()->assertDontSee('finance-appearance.css');
    config()->set('finance.orbita_enabled', true);
    $orbita = $this->get($url)->assertOk()->assertSee('finance-appearance.css')->assertSee('Comida de cierre');
    foreach (['monthTotals', 'yearTotals', 'expenseCategoryRows', 'expenseConceptRows', 'importantConceptRows',
        'spendingOpportunityRows', 'dailyRows', 'weeklyRows', 'fortnightRows', 'monthlyRows', 'yearlyRows', 'reportChartData'] as $field) {
        expect($orbita->viewData($field))->toEqual($classic->viewData($field));
    }

    expect($orbita->viewData('monthTotals')['expenses'])->toBe(50.10)
        ->and($orbita->viewData('monthTotals')['net'])->toBe(-50.10)
        ->and($orbita->viewData('yearTotals')['expenses'])->toBe(131.25)
        ->and($orbita->viewData('expenseConceptRows')->sole()['name'])->toBe('Comida de cierre')
        ->and($orbita->viewData('dailyRows')->last()['expenses'])->toBe(37.85)
        ->and($orbita->viewData('monthlyRows')->firstWhere('range', '2027-02')['expenses'])->toBe(50.10)
        ->and($orbita->viewData('reportChartData')['yearPerspective']['series'][1]['data'][1])->toBe(50.10);
});

it('changes pending counts only after applying a grouped correction to the selected month', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $first = reviewExpense($this->actor, '2027-02-01', 'Recarga inicial', '30.00');
    $last = reviewExpense($this->actor, '2027-02-28', 'Recarga final', '22.55');
    $other = reviewExpense($this->actor, '2027-03-01', 'Recarga posterior', '15.00');
    $foreign = reviewExpense(User::factory()->create(), '2027-02-01', 'Recarga ajena', '75.00');
    $month = ['month' => '2027-02'];
    $url = route('finance.monthly-review.index', $month);
    $review = fn () => $this->get($url)->assertOk()->assertDontSee('Recarga ajena');
    $pending = function (int $count) use ($other) {
        $page = $this->get(route('finance.pending.index'))->assertOk()->assertDontSee('Recarga ajena');
        $summary = $page->viewData('summary');
        $group = collect($page->viewData('groups'))->firstWhere('key', 'movements_without_category');
        expect($summary)->toBe(app(FinancePendingResolutionService::class)->summaryCounts($this->actor))
            ->and($summary['total'])->toBe($count)
            ->and($summary['groups']['movements_without_category'])->toBe($count)
            ->and($group['items'])->toHaveCount($count)
            ->and($group['items'][0]['url'])->toBe(route('finance.movements.edit', $other->id));
    };

    $before = $review()->viewData('review');
    $suggestion = collect($before['suggestions'])->where('type', 'category_missing')->sole();
    expect($before['movements_count'])->toBe(2)
        ->and($before['applyable_count'])->toBe(1)
        ->and($suggestion['movement_ids'])->toBe([$first->id, $last->id]);
    $params = ['key' => $suggestion['key']] + $month;
    $this->post(route('finance.monthly-review.ignore', $params))->assertRedirect($url)->assertSessionHas('success');
    $hidden = $review()->assertViewHas('ignoredCount', 1)->assertDontSee('Recarga final');
    expect($hidden->viewData('review')['applyable_count'])->toBe(0);
    $pending(3);

    $this->post(route('finance.monthly-review.restore-ignored', $month))->assertRedirect($url)->assertSessionHas('success');
    $restored = $review()->assertViewHas('ignoredCount', 0)->assertSee('Recarga final');
    expect($restored->viewData('review')['suggestions'])->toBe($before['suggestions']);
    $pending(3);

    $apply = route('finance.monthly-review.apply', $params);
    $this->post($apply)->assertRedirect($url)->assertSessionHas('success');
    expect($review()->viewData('review')['applyable_count'])->toBe(0)
        ->and($first->fresh()->category_id)->toBe($suggestion['category_id'])
        ->and($last->fresh()->category_id)->toBe($suggestion['category_id'])
        ->and($other->fresh()->category_id)->toBeNull()
        ->and($foreign->fresh()->category_id)->toBeNull();
    $this->post($apply)->assertRedirect($url)->assertSessionHas('error');
    $pending(1);
})->with([false, true]);

it('preserves owner report filters in CSV and Excel and forbids both downloads for other users', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    makeFinanceOwner($this->actor);
    $food = Category::where('user_id', $this->actor->id)->where('name', 'Comida')->sole();
    reviewExpense($this->actor, '2027-02-28', 'Comida de cierre', '37.85', $food);
    reviewExpense($this->actor, '2027-02-01', 'Sin categoría', '60.00');
    reviewExpense($this->actor, '2027-03-01', 'Otro mes', '80.00', $food);
    $filter = ['month' => '2027-02', 'year' => 2027, 'category_id' => $food->id];
    $csv = route('finance.reports.export', $filter + ['format' => 'csv']);
    $excel = route('finance.reports.export', $filter + ['format' => 'xlsx']);
    $directory = storage_path('framework/testing/reports-'.Str::uuid());
    $this->partialMock(FinanceCsvExportService::class)->shouldReceive('exportDirectory')->andReturn($directory);
    try {
        $this->get(route('finance.reports.index', $filter))->assertOk()->assertSee($csv)->assertSee($excel);
        $csvPath = $this->get($csv)->assertDownload()->baseResponse->getFile()->getPathname();
        $excelPath = $this->get($excel)->assertDownload()->baseResponse->getFile()->getPathname();
        $book = IOFactory::load($excelPath);
        $lines = file($csvPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $row = str_getcsv(end($lines), ',', '"', '');
        $sheet = $book->getActiveSheet();
        expect($lines)->toHaveCount(5)
            ->and($row[5])->toBe('Comida de cierre')
            ->and($row[6])->toBe('37.85')
            ->and($sheet->getHighestDataRow('F'))->toBe(6)
            ->and($sheet->getCell('F6')->getValue())->toBe($row[5])
            ->and($sheet->getCell('G6')->getValue())->toBe((float) $row[6]);
        $book->disconnectWorksheets();
    } finally {
        File::deleteDirectory($directory);
    }

    $this->actingAs(User::factory()->create());
    $this->get(route('finance.reports.index'))->assertOk()->assertDontSee(route('finance.reports.export'));
    $this->get($csv)->assertForbidden();
    $this->get($excel)->assertForbidden();
})->with([false, true]);

it('keeps line errors and warnings in the historical preview across appearances without writing finance records', function () {
    $contents = implode("\n", [
        'fecha,tipo,descripcion,monto,cuenta',
        '2027-02-10,ingreso,Abono de ejemplo,40.15,Cuenta inexistente',
        '2027-02-11,egreso,Cargo de ejemplo,0,Efectivo',
    ]);
    $url = route('finance.imports.historical.index');
    $previews = [];
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        foreach ([false, true] as $enabled) {
            config()->set('finance.orbita_enabled', $enabled);
            $this->post(route('finance.imports.historical.preview'), [
                'file' => UploadedFile::fake()->createWithContent('ejemplo.csv', $contents),
            ])->assertRedirect($url)->assertSessionHas('success');
            $page = $this->get($url)->assertOk()->assertSeeInOrder([
                'Abono de ejemplo', 'Cuenta no encontrada', 'Cargo de ejemplo', 'Monto inválido.',
            ]);
            $previews[] = Arr::except($page->viewData('preview'), ['preview_id']);
        }
        $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) =>
            preg_match('/^\s*(insert|update|delete|replace)\b.*finance_/i', $sql));
        expect($writes)->toBeEmpty();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    [$classic, $orbita] = $previews;
    expect($orbita)->toBe($classic)
        ->and($orbita['valid_count'])->toBe(1)
        ->and($orbita['warning_count'])->toBe(1)
        ->and($orbita['error_count'])->toBe(1)
        ->and(array_column($orbita['rows'], 'line'))->toBe([2, 3])
        ->and($orbita['rows'][0]['warnings'])->toHaveCount(1)
        ->and($orbita['rows'][1]['errors'])->toBe(['Monto inválido.'])
        ->and(Movement::count())->toBe(0);
});

it('rejects stale confirmations and cancellations from another tab and clears the current preview on cancel', function () {
    config()->set('finance.orbita_enabled', true);
    $index = route('finance.imports.historical.index');
    $store = route('finance.imports.historical.store');
    $cancel = route('finance.imports.historical.cancel');
    $key = 'finance_historical_import_preview';
    $upload = function (string $description) use ($index, $cancel) {
        $csv = "fecha,tipo,descripcion,monto\n2027-02-01,egreso,{$description},15.25";
        $this->post(route('finance.imports.historical.preview'), [
            'file' => UploadedFile::fake()->createWithContent('ejemplo.csv', $csv),
        ])->assertRedirect($index)->assertSessionHas('success');
        $page = $this->get($index)->assertOk()->assertSee($cancel)->assertSee($description);
        $id = $page->viewData('preview')['preview_id'];
        $page->assertSee('name="preview_id"', false)->assertSee($id);

        return $id;
    };

    $old = $upload('Primer archivo');
    $current = $upload('Segundo archivo');
    expect($current)->not->toBe($old);
    foreach ([$store, $cancel] as $action) {
        foreach ([[], ['preview_id' => $old]] as $payload) {
            $this->from($index)->post($action, $payload)->assertRedirect()->assertSessionHas($key.'.preview_id', $current);
            expect(Movement::count())->toBe(0);
        }
    }

    $this->post($cancel, ['preview_id' => $current])->assertRedirect()->assertSessionMissing($key);
    $this->get($index)->assertOk()->assertDontSee('Segundo archivo');
    $this->post($store, ['preview_id' => $current])->assertRedirect()->assertSessionMissing($key);
    expect(Movement::count())->toBe(0);
});

it('discards the previous historical preview when the replacement file fails validation or parsing', function () {
    $index = route('finance.imports.historical.index');
    $preview = route('finance.imports.historical.preview');
    $key = 'finance_historical_import_preview';
    foreach ([[], ['file' => UploadedFile::fake()->createWithContent('sin-columnas.csv', 'fecha,monto')]] as $invalid) {
        $this->post($preview, [
            'file' => UploadedFile::fake()->createWithContent('valido.csv', "fecha,tipo,descripcion,monto\n2027-02-01,egreso,Anterior,23.40"),
        ])->assertRedirect($index)->assertSessionHas($key);
        $this->from($index)->post($preview, $invalid)->assertRedirect()->assertSessionMissing($key);
        $this->get($index)->assertOk()->assertDontSee(route('finance.imports.historical.store'));
    }
    expect(Movement::count())->toBe(0);
});

it('flags impossible dates, malformed amounts and unknown differences without importing them', function () {
    $csv = "fecha,tipo,descripcion,monto,diferencia_conciliacion\n"
        ."2027-02-31,egreso,Fuera del calendario,10,0\n"
        ."2027-02-14,egreso,Importe inválido,abc10,0\n"
        ."2027-02-15,egreso,Sin conciliar,15,x\n"
        ."28/02/2027,egreso,Correcto,45.75,0\n";
    $this->post(route('finance.imports.historical.preview'), [
        'file' => UploadedFile::fake()->createWithContent('ejemplo.csv', $csv),
    ])->assertRedirect(route('finance.imports.historical.index'));
    $preview = session('finance_historical_import_preview');
    expect(array_column($preview['rows'], 'valid'))->toBe([false, false, false, true]);
    $this->post(route('finance.imports.historical.store'), ['preview_id' => $preview['preview_id']])
        ->assertRedirect(route('finance.movements.index'));
    expect(Movement::where('user_id', $this->actor->id)->sole()->description)->toBe('Correcto');
});

it('only returns from movement editing to the requested internal review or pending list', function () {
    $movement = reviewExpense($this->actor, '2027-02-28', 'Sin clasificar', '42.30');
    $review = route('finance.monthly-review.index', ['month' => '2027-02']);
    $pending = route('finance.pending.index');
    foreach ([
        $review.'&extra=1' => $review,
        $pending => $pending,
        'https://example.invalid/finanzas/pendientes' => route('finance.movements.index'),
    ] as $input => $expected) {
        $this->get(route('finance.movements.edit', ['movement' => $movement, 'return_to' => $input]))
            ->assertOk()->assertViewHas('returnTo', $expected);
    }
});
