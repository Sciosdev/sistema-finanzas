<?php

use App\Models\Finance\ExpectedIncome;
use App\Models\Finance\Movement;
use App\Models\Finance\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->months = ['source_month' => '2026-11', 'target_month' => '2026-12'];
    $this->actingAs($this->user);
});

function incomeForTemplate(User $user, string $name, array $attributes = []): ExpectedIncome
{
    return ExpectedIncome::create($attributes + [
        'user_id' => $user->id,
        'name' => $name,
        'period_month' => '2026-11-01',
        'due_date' => '2026-11-15',
        'amount' => 4500,
        'status' => 'pending',
    ]);
}

it('opens income selection without writing, selecting debt, or offering automatic rent', function () {
    incomeForTemplate($this->user, 'Quincena');
    incomeForTemplate($this->user, 'Préstamo pendiente', ['exclude_from_forecast' => true]);
    incomeForTemplate($this->user, 'Renta de contrato 83', ['import_key' => 'rental-contract:83:2026-11']);
    incomeForTemplate(User::factory()->create(), 'Ingreso ajeno');

    $this->get(route('finance.expected-incomes.index', ['month' => '2026-11']))
        ->assertOk()->assertSee(route('finance.expected-incomes.copy-preview'), false);
    $preview = $this->get(route('finance.expected-incomes.copy-preview', $this->months))
        ->assertOk()->assertSee('Quincena')->assertSee('Préstamo pendiente')->assertSee('Fuera de la previsión')
        ->assertDontSee('Renta de contrato 83')->assertDontSee('Ingreso ajeno');
    preg_match_all('/<input\b[^>]*\bname="selected\[\]"[^>]*>/i', $preview->getContent(), $checkboxes);
    expect($checkboxes[0])->toHaveCount(2);
    foreach ($checkboxes[0] as $checkbox) {
        expect($checkbox)->not->toMatch('/\schecked\b/i');
    }
    expect(ExpectedIncome::whereDate('period_month', '2026-12-01')->exists())->toBeFalse();
});

it('copies both paydays from the same payer, remembers revised dates on retry and leaves out unselected rows', function () {
    $payer = Person::create(['user_id' => $this->user->id, 'name' => 'SCIOS', 'type' => 'other']);
    $first = incomeForTemplate($this->user, 'SCIOS', [
        'person_id' => $payer->id, 'status' => 'received', 'received_amount' => 4500, 'received_on' => '2026-11-13',
    ]);
    $second = incomeForTemplate($this->user, 'SCIOS', ['person_id' => $payer->id, 'due_date' => '2026-11-30', 'amount' => 5000]);
    $occasional = incomeForTemplate($this->user, 'Trabajo entregado');
    $this->get(route('finance.expected-incomes.copy-preview', $this->months))->assertOk()
        ->assertSee('15/11/2026')->assertSee('30/11/2026');
    $review = $this->months + [
        'reviewed' => '1', 'selected' => [$first->id, $second->id],
        'drafts' => [
            $first->id => ['due_date' => '2026-12-16', 'amount' => '4510.25'],
            $second->id => ['due_date' => '2026-12-30', 'amount' => '5000'],
            $occasional->id => ['due_date' => 'no elegida', 'amount' => 'no elegido'],
        ],
    ];
    foreach ([1, 2] as $attempt) {
        $this->post(route('finance.expected-incomes.copy'), $review)
            ->assertSessionHasNoErrors()->assertRedirect(route('finance.expected-incomes.index', ['month' => '2026-12']));
    }
    $copies = ExpectedIncome::whereDate('period_month', '2026-12-01')->orderBy('due_date')->get();
    expect($copies->pluck('name')->all())->toBe(['SCIOS', 'SCIOS'])
        ->and($copies->pluck('amount')->all())->toBe(['4510.25', '5000.00'])
        ->and($copies->map(fn ($income) => $income->due_date->toDateString())->all())->toBe(['2026-12-16', '2026-12-30'])
        ->and($copies->pluck('status')->all())->toBe(['pending', 'pending'])
        ->and($copies->sum('received_amount'))->toEqual(0)
        ->and(Movement::count())->toBe(0)
        ->and($first->fresh()->received_amount)->toBe('4500.00');
});

it('keeps an existing second payday and still copies the missing first payday', function () {
    $first = incomeForTemplate($this->user, 'SCIOS');
    $second = incomeForTemplate($this->user, 'SCIOS', ['due_date' => '2026-11-30', 'amount' => 5000]);
    $this->get(route('finance.expected-incomes.copy-preview', $this->months))->assertOk();
    $alreadyRecorded = incomeForTemplate($this->user, 'SCIOS', [
        'period_month' => '2026-12-01', 'due_date' => '2026-12-30', 'amount' => 5000,
        'received_amount' => 1000, 'status' => 'partial',
    ]);
    $this->post(route('finance.expected-incomes.copy'), $this->months + [
        'reviewed' => '1', 'selected' => [$first->id, $second->id],
    ])->assertSessionHasNoErrors();
    expect(ExpectedIncome::whereDate('period_month', '2026-12-01')->count())->toBe(2)
        ->and(ExpectedIncome::whereDate('due_date', '2026-12-15')->sole()->amount)->toBe('4500.00')
        ->and($alreadyRecorded->fresh()->received_amount)->toBe('1000.00')
        ->and($alreadyRecorded->fresh()->status)->toBe('partial');
});

it('preserves the forecast exclusion when a debt is deliberately selected', function () {
    $debt = incomeForTemplate($this->user, 'Deuda anterior', ['exclude_from_forecast' => true]);
    $this->post(route('finance.expected-incomes.copy'), $this->months + [
        'reviewed' => '1', 'selected' => [$debt->id],
    ])->assertSessionHasNoErrors();
    expect(ExpectedIncome::whereDate('period_month', '2026-12-01')->sole()->exclude_from_forecast)->toBeTrue();
});

it('allows replacing a payday moved to a different month without duplicating it on later moves', function () {
    $source = incomeForTemplate($this->user, 'Primera quincena');
    $selection = $this->months + ['reviewed' => '1', 'selected' => [$source->id]];
    $this->post(route('finance.expected-incomes.copy'), $selection)->assertSessionHasNoErrors();
    $copy = ExpectedIncome::whereDate('period_month', '2026-12-01')->sole();
    $details = ['name' => $source->name, 'amount' => $source->amount];
    $this->put(route('finance.expected-incomes.update', $copy), $details + [
        'period_month' => '2027-01', 'due_date' => '2027-01-15',
    ])->assertSessionHasNoErrors()->assertRedirect(route('finance.expected-incomes.index', ['month' => '2027-01']));
    $this->post(route('finance.expected-incomes.copy'), $selection)->assertSessionHasNoErrors();
    $replacement = ExpectedIncome::whereDate('period_month', '2026-12-01')->sole();
    foreach ([$copy, $source] as $income) {
        $this->put(route('finance.expected-incomes.update', $income), $details + [
            'period_month' => '2026-12', 'due_date' => '2026-12-15',
        ])->assertSessionHasErrors('period_month');
    }
    expect($source->fresh()->period_month->format('Y-m'))->toBe('2026-11')
        ->and($copy->fresh()->period_month->format('Y-m'))->toBe('2027-01')
        ->and(ExpectedIncome::whereDate('period_month', '2026-12-01')->sole()->id)->toBe($replacement->id);
});

it('rejects an invalid review atomically', function (string $case) {
    $valid = incomeForTemplate($this->user, 'Ingreso personal');
    $selection = [$valid->id];
    $drafts = [];
    $error = 'selected';
    switch ($case) {
        case 'selección vacía':
            $selection = [];
            break;
        case 'otro usuario':
            $selection[] = incomeForTemplate(User::factory()->create(), 'Ingreso ajeno')->id;
            break;
        case 'renta automática':
            $selection[] = incomeForTemplate($this->user, 'Renta', ['import_key' => 'rental-contract:1:2026-11'])->id;
            break;
        case 'importe inválido':
            $drafts[$valid->id] = ['amount' => -75];
            $error = 'drafts.'.$valid->id.'.amount';
            break;
    }
    $this->from(route('finance.expected-incomes.copy-preview', $this->months))
        ->post(route('finance.expected-incomes.copy'), $this->months + [
            'reviewed' => '1', 'selected' => $selection, 'drafts' => $drafts,
        ])->assertSessionHasErrors($error);
    expect(ExpectedIncome::whereDate('period_month', '2026-12-01')->exists())->toBeFalse();
})->with(['selección vacía', 'otro usuario', 'renta automática', 'importe inválido']);
