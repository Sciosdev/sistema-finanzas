<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
});

function dashboardReconciliationText(TestResponse $response): string
{
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

    return (new DOMXPath($document))->evaluate('string(//*[@id="indicator-detail"])');
}

it('explains the saved cut with its opening balance and excludes later movements from that detail', function (int $declared, int $difference) {
    $user = User::factory()->create();
    $cash = $user->financeAccounts()->create([
        'name' => 'Caja de prueba', 'type' => 'cash', 'opening_balance' => 1000,
    ]);
    $user->financeMovements()->create([
        'account_id' => $cash->id, 'happened_on' => '2026-12-02', 'movement_type' => 'income',
        'amount' => 500, 'description' => 'Ingreso antes del corte',
    ]);

    $this->actingAs($user)->post(route('finance.cuts.store'), [
        'cut_date' => '2026-12-10', 'balances' => [$cash->id => $declared],
    ])->assertSessionHasNoErrors()->assertRedirect();
    $cut = $user->financeDailyCuts()->sole();
    $original = $cut->getRawOriginal();

    $user->financeMovements()->create([
        'account_id' => $cash->id, 'happened_on' => '2026-12-12', 'movement_type' => 'expense',
        'amount' => 75, 'description' => 'Egreso después del corte',
    ]);

    $response = $this->get(route('finance.dashboard', ['month' => '2026-12', 'detail' => 'cut-difference']))->assertOk();
    $summary = $response->viewData('summary');
    $detail = $response->viewData('cutDifferenceDetail');
    expect($summary['expected_leftover'])->toBe(425.0)
        ->and($summary['difference'])->toBe((float) $difference)
        ->and($detail['amount'])->toBe($summary['difference'])
        ->and(dashboardReconciliationText($response))
        ->toContain('10/12/2026', 'Saldo esperado al corte', '$1,500.00', 'Saldo real del corte', '$'.number_format($declared, 2))
        ->not->toContain('$425.00')
        ->and($cut->refresh()->getRawOriginal())->toBe($original);
})->with([
    'balanced' => [1500, 0],
    'shortfall' => [1460, 40],
    'surplus' => [1520, -20],
]);

it('leaves reconciliation empty when only other months or other users have cuts', function () {
    $user = User::factory()->create();
    $user->financeDailyCuts()->create(['cut_date' => '2026-11-30', 'real_total' => 1200]);
    User::factory()->create()->financeDailyCuts()->create(['cut_date' => '2026-12-10', 'real_total' => 2300]);

    $response = $this->actingAs($user)
        ->get(route('finance.dashboard', ['month' => '2026-12', 'detail' => 'cut-difference']))
        ->assertOk();
    $detail = $response->viewData('cutDifferenceDetail');
    expect($detail['amount'])->toBeNull()
        ->and($detail['items'])->toBe([])
        ->and(dashboardReconciliationText($response))
        ->toContain('No hay un corte registrado en el mes seleccionado.')
        ->not->toContain('$');
});

it('keeps today, the monthly net and the recorded balance distinct after a movement and cut', function () {
    config()->set('finance.orbita_enabled', true);
    $user = User::factory()->create();
    $cash = $user->financeAccounts()->create([
        'name' => 'Caja de prueba', 'type' => 'cash', 'opening_balance' => 1000,
    ]);
    $url = route('finance.dashboard', ['month' => '2026-12', 'detail' => 'cut-difference']);
    $this->actingAs($user)->from($url);
    foreach (['income' => 300, 'expense' => 100] as $type => $amount) {
        $this->post(route('finance.movements.store'), [
            'happened_on' => '2026-12-02', 'account_id' => $cash->id,
            'movement_type' => $type, 'amount' => $amount, 'description' => 'Prueba '.$type,
        ])->assertSessionHasNoErrors()->assertRedirect($url);
    }
    $this->post(route('finance.cuts.store'), [
        'cut_date' => '2026-12-03', 'balances' => [$cash->id => 1200],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $report = $this->get($url)->assertOk();
    $data = $report->viewData('summary');
    expect($user->financeMovements()->count())->toBe(2)
        ->and($user->financeDailyCuts()->count())->toBe(1)
        ->and($data['expected_leftover'])->toBe(200.0)
        ->and($data['real_total'])->toBe(1200.0)
        ->and($data['difference'])->toBe(0.0)
        ->and($report->viewData('availableTotal'))->toBe(1200.0)
        ->and(dashboardReconciliationText($report))->toContain('$1,200.00', '$0.00')->not->toContain('$200.00');

    $prior = $this->get(route('finance.dashboard', ['month' => '2026-11']))->assertOk();
    expect($prior->viewData('summary')['latest_cut'])->toBeNull()
        ->and($prior->viewData('summary')['expected_leftover'])->toBe(0.0)
        ->and($prior->viewData('availableTotal'))->toBe(1200.0);
});
