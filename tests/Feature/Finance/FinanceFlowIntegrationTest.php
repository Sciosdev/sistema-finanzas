<?php

use App\Models\Finance\ExpectedIncome;
use App\Models\Finance\Movement;
use App\Models\Finance\PlannedPayment;
use App\Models\Finance\Reminder;
use App\Models\Finance\RentalContract;
use App\Models\User;
use App\Services\Finance\FinanceCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2027, 1, 31)->setTime(12, 0));
    config()->set('finance.orbita_enabled', true);
});

function flowJanuaryItem(User $user, string $name): array
{
    return [
        'user_id' => $user->id, 'name' => $name, 'amount' => '200.25',
        'period_month' => '2027-01-01', 'due_date' => '2027-01-31', 'status' => 'pending',
    ];
}

it('cancels the review, then confirms the selected February entry only once', function (string $section, string $model, bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $user = User::factory()->create();
    $other = User::factory()->create();
    app(FinanceCatalogService::class)->ensureForUser($user);
    $source = $model::create(flowJanuaryItem($user, 'Servicio de enero') + ($model === PlannedPayment::class ? [
        'is_automatic_charge' => true, 'is_forced_charge_window' => true,
        'charge_window_before_days' => 2, 'charge_window_after_days' => 1,
    ] : []));
    $model::create(flowJanuaryItem($user, 'Concepto ocasional'));
    $model::create(flowJanuaryItem($other, 'Concepto de otro perfil'));
    $months = ['source_month' => '2027-01', 'target_month' => '2027-02'];
    $origin = route("finance.$section.index", ['month' => '2027-01']);
    $destination = route("finance.$section.index", ['month' => '2027-02']);
    $review = route("finance.$section.copy-preview", $months);
    $post = route("finance.$section.copy");

    $page = $this->actingAs($user)->get($review)->assertOk()
        ->assertSee('Servicio de enero')->assertDontSee('Concepto de otro perfil');
    $document = new DOMDocument;
    $document->loadHTML($page->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $dom = new DOMXPath($document);
    $form = "//form[@action='$post']";
    $value = fn (string $key) => $dom->evaluate("string($form//input[@name='$key']/@value)");
    $cancel = $dom->evaluate("string($form//a[@data-copy-cancel]/@href)");
    expect($cancel)->toBe($origin)
        ->and($value('source_month'))->toBe('2027-01')
        ->and($value('target_month'))->toBe('2027-02')
        ->and($value('reviewed'))->toBe('1')
        ->and($value("drafts[{$source->id}][due_date]"))->toBe('2027-02-28');

    $this->get($cancel)->assertOk();
    expect($model::count())->toBe(3)
        ->and($source->fresh()->due_date->toDateString())->toBe('2027-01-31')
        ->and(Movement::count())->toBe(0);

    $this->get($review)->assertOk();
    $selection = $months + [
        'reviewed' => 1, 'selected' => [$source->id],
        'drafts' => [$source->id => ['amount' => '210.75', 'due_date' => '2027-02-28']],
    ];
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $this->post($post, $selection)->assertSessionHasNoErrors()->assertRedirect($destination);
    }
    $this->get($destination)->assertOk()->assertSee('Servicio de enero')->assertDontSee('Concepto ocasional');
    $copy = $model::whereDate('period_month', '2027-02-01')->sole();
    expect($copy->user_id)->toBe($user->id)
        ->and($copy->amount)->toBe('210.75')
        ->and($copy->due_date->toDateString())->toBe('2027-02-28')
        ->and($copy->status)->toBe('pending')
        ->and($copy->movement_id)->toBeNull()
        ->and($source->fresh()->amount)->toBe('200.25')
        ->and(Movement::count())->toBe(0);
    if ($copy instanceof PlannedPayment) {
        expect($copy->chargeWindowStart()?->toDateString())->toBe('2027-02-26')
            ->and($copy->chargeWindowEnd()?->toDateString())->toBe('2027-03-01');
    }
})->with([
    'planned' => ['planned', PlannedPayment::class],
    'expected incomes' => ['expected-incomes', ExpectedIncome::class],
])->with(['classic only' => [false], 'appearance picker' => [true]]);

it('keeps real expenses unchanged while linking and reverting an overdue obligation', function () {
    $user = User::factory()->create();
    $payment = PlannedPayment::create(['due_date' => '2027-01-25'] + flowJanuaryItem($user, 'Servicio vencido'));
    $expense = $user->financeMovements()->create([
        'happened_on' => '2027-01-29', 'movement_type' => 'expense', 'amount' => $payment->amount,
        'description' => 'Recibo de prueba', 'source' => 'manual',
    ]);
    $dashboard = route('finance.dashboard', ['month' => '2027-01']);
    $summary = fn () => $this->get($dashboard)->assertOk()->viewData('summary');
    $this->actingAs($user)->get(route('finance.planned.link', $payment))->assertOk()->assertSee('Recibo de prueba');
    $before = $summary();
    expect($before['payment_obligations']->sole()['is_overdue'])->toBeTrue()
        ->and($before['pending_payments'])->toBe(200.25);

    $this->post(route('finance.planned.link-movement', $payment), ['movement_id' => $expense->id])
        ->assertRedirect(route('finance.planned.index', ['month' => '2027-01']));
    $linked = $summary();
    expect($linked['expenses'])->toBe(200.25)
        ->and($linked['pending_payments'])->toBe(0.0)
        ->and($payment->fresh()->movement_id)->toBe($expense->id);

    $this->post(route('finance.planned.revert', $payment))->assertSessionHas('success');
    $after = $summary();
    expect($after['pending_payments'])->toBe($before['pending_payments'])
        ->and($after['expenses'])->toBe(200.25)
        ->and($payment->fresh()->movement_id)->toBeNull()
        ->and($user->financeMovements()->sole()->id)->toBe($expense->id);
});

it('does not reuse a generated expense to settle another planned payment', function () {
    $user = User::factory()->create();
    $original = PlannedPayment::create(flowJanuaryItem($user, 'Primer servicio'));
    $second = PlannedPayment::create(flowJanuaryItem($user, 'Segundo servicio'));
    $this->actingAs($user)->post(route('finance.planned.paid', $original))->assertSessionHas('success');
    $expense = $user->financeMovements()->sole();

    $this->post(route('finance.planned.link-movement', $second), ['movement_id' => $expense->id])->assertRedirect();
    expect($original->fresh()->movement_id)->toBe($expense->id)
        ->and($second->fresh()->movement_id)->toBeNull()
        ->and($second->fresh()->status)->toBe('pending')
        ->and($user->financeMovements()->count())->toBe(1);
});

it('preserves the original expense when undoing an old shared link', function () {
    $user = User::factory()->create();
    $original = PlannedPayment::create(flowJanuaryItem($user, 'Servicio pagado'));
    $this->actingAs($user)->post(route('finance.planned.paid', $original))->assertSessionHas('success');
    $expense = $user->financeMovements()->sole();
    // Datos históricos que ya compartían el mismo egreso antes de la validación.
    $legacy = PlannedPayment::create([
        'status' => 'paid', 'paid_amount' => $expense->amount, 'movement_id' => $expense->id,
    ] + flowJanuaryItem($user, 'Vínculo anterior'));

    $this->post(route('finance.planned.revert', $legacy))->assertRedirect();
    expect($user->financeMovements()->sole()->id)->toBe($expense->id)
        ->and($original->fresh()->movement_id)->toBe($expense->id)
        ->and($legacy->fresh()->movement_id)->toBeNull()
        ->and($legacy->fresh()->status)->toBe('pending');
});

it('matches partial collections to the dashboard and removes only the requested link', function () {
    $user = User::factory()->create();
    $income = ExpectedIncome::create(flowJanuaryItem($user, 'Cobro de enero'));
    $deposit = $user->financeMovements()->create([
        'happened_on' => '2027-01-29', 'movement_type' => 'income', 'amount' => '80.10',
        'description' => 'Depósito previo', 'source' => 'manual',
    ]);
    $summary = fn () => $this->get(route('finance.dashboard'))->assertOk()->viewData('summary');
    $link = route('finance.expected-incomes.link-movement', $income);
    $this->actingAs($user)->get(route('finance.expected-incomes.link', $income))->assertOk()->assertSee('Depósito previo');
    $this->post($link, ['movement_id' => $deposit->id])->assertSessionHas('success');
    $this->post($link, ['movement_id' => $deposit->id])->assertRedirect();
    $partial = $summary();
    expect($income->payments()->count())->toBe(1)
        ->and($income->fresh()->status)->toBe('partial')
        ->and($partial['income'])->toBe(80.10)
        ->and($partial['pending_expected_income'])->toBe(120.15);
    $first = $income->payments()->sole();

    $this->post(route('finance.expected-incomes.received', $income), ['amount' => '120.15'])->assertSessionHas('success');
    $completed = $summary();
    $last = $income->payments()->whereKeyNot($first->id)->sole();
    expect($completed['pending_expected_income'])->toBe(0.0)
        ->and($completed['income'])->toBe(200.25)
        ->and($income->fresh()->status)->toBe('received');

    $this->delete(route('finance.expected-incomes.payments.destroy', $first))->assertSessionHas('success');
    $after = $summary();
    expect($income->fresh()->movement_id)->toBe($last->movement_id)
        ->and($income->payments()->sole()->id)->toBe($last->id)
        ->and($after['pending_expected_income'])->toBe(80.10)
        ->and($after['income'])->toBe(200.25)
        ->and($user->financeMovements()->count())->toBe(2)
        ->and($deposit->fresh()->amount)->toBe('80.10');
});

it('splits a single deposit across expectations without spending the same cent twice', function () {
    $user = User::factory()->create();
    $first = ExpectedIncome::create(flowJanuaryItem($user, 'Primer cobro'));
    $second = ExpectedIncome::create(flowJanuaryItem($user, 'Segundo cobro'));
    $deposit = $user->financeMovements()->create([
        'happened_on' => '2027-01-29', 'movement_type' => 'income', 'amount' => '185.35',
        'description' => 'Depósito para dos cobros', 'source' => 'manual',
    ]);
    $link = fn (ExpectedIncome $income) => route('finance.expected-incomes.link-movement', $income);
    $this->actingAs($user)->post($link($first), ['movement_id' => $deposit->id, 'amount_applied' => '80.10'])
        ->assertSessionHas('success');
    $this->post($link($second), ['movement_id' => $deposit->id, 'amount_applied' => '105.26'])
        ->assertSessionHas('error');
    expect($second->payments()->count())->toBe(0)
        ->and($second->fresh()->movement_id)->toBeNull();

    $this->post($link($second), ['movement_id' => $deposit->id])->assertSessionHas('success');
    $summary = $this->get(route('finance.dashboard'))->assertOk()->viewData('summary');
    expect($first->payments()->sole()->amount_applied)->toBe('80.10')
        ->and($second->payments()->sole()->amount_applied)->toBe('105.25')
        ->and($first->fresh()->movement_id)->toBe($deposit->id)
        ->and($second->fresh()->movement_id)->toBe($deposit->id)
        ->and($user->financeMovements()->sole()->amount)->toBe('185.35')
        ->and($summary['income'])->toBe(185.35)
        ->and($summary['pending_expected_income'])->toBe(215.15);
});

it('isolates movement links even for the financial owner', function (string $section, string $model, string $type) {
    $owner = makeFinanceOwner(User::factory()->create());
    $member = User::factory()->create();
    $item = $model::create(flowJanuaryItem($owner, 'Concepto propio'));
    $foreign = $member->financeMovements()->create([
        'happened_on' => '2027-01-30', 'movement_type' => $type, 'amount' => $item->amount,
        'description' => 'Movimiento de otro perfil', 'source' => 'manual',
    ]);
    $link = route("finance.$section.link", $item);
    $save = route("finance.$section.link-movement", $item);

    $this->actingAs($owner)->get($link)->assertOk()->assertDontSee('Movimiento de otro perfil');
    $this->post($save, ['movement_id' => $foreign->id])->assertSessionHasErrors('movement_id');
    $this->actingAs($member)->get($link)->assertForbidden();
    $this->post($save, ['movement_id' => $foreign->id])->assertForbidden();
    expect($item->fresh()->status)->toBe('pending')
        ->and($item->fresh()->movement_id)->toBeNull()
        ->and($owner->financeMovements()->count())->toBe(0)
        ->and($member->financeMovements()->sole()->id)->toBe($foreign->id);
})->with([
    'expenses' => ['planned', PlannedPayment::class, 'expense'],
    'deposits' => ['expected-incomes', ExpectedIncome::class, 'income'],
]);

it('schedules one next occurrence after a repeated reminder action', function (string $action, string $status) {
    $user = User::factory()->create();
    $reminder = Reminder::create([
        'user_id' => $user->id, 'title' => 'Aviso mensual de prueba', 'reminder_type' => 'recurring_payment',
        'recurrence' => 'monthly', 'notify_days_before' => 3, 'due_date' => '2027-01-31',
        'status' => 'pending', 'amount' => '55.50',
    ]);
    $resolve = route("finance.reminders.$action", $reminder);
    $summary = fn () => $this->get(route('finance.dashboard'))->assertOk()->viewData('reminderSummary');

    $this->actingAs(User::factory()->create())->post($resolve)->assertForbidden();
    $this->actingAs($user);
    expect($summary()['soon_total'])->toBe(1);
    $this->post($resolve)->assertSessionHas('success');
    $this->post($resolve)->assertRedirect();

    $next = Reminder::where('user_id', $user->id)->where('status', 'pending')->sole();
    $after = $summary();
    expect(Reminder::count())->toBe(2)
        ->and($reminder->fresh()->status)->toBe($status)
        ->and($next->due_date->toDateString())->toBe('2027-02-28')
        ->and($next->title)->toBe($reminder->title)
        ->and($next->recurrence)->toBe('monthly')
        ->and($next->notify_days_before)->toBe(3)
        ->and($after['upcoming']->sole()->id)->toBe($next->id)
        ->and($after['pending_total'])->toBe(1)
        ->and($after['soon_total'])->toBe(0)
        ->and(Movement::count())->toBe(0);
})->with([
    'completed' => ['complete', 'done'],
    'skipped' => ['skip', 'skipped'],
]);

it('counts reminders within the notice period beyond the first eight dashboard entries', function () {
    $user = User::factory()->create();
    $base = [
        'user_id' => $user->id, 'reminder_type' => 'other', 'recurrence' => 'none',
        'notify_days_before' => 3, 'status' => 'pending',
    ];
    foreach (range(1, 9) as $days) {
        Reminder::create($base + ['title' => "Vencido $days", 'due_date' => today()->subDays($days)]);
    }
    Reminder::create($base + ['title' => 'Dentro del plazo', 'due_date' => today()->addDays(3)]);
    Reminder::create($base + ['title' => 'Fuera del plazo', 'due_date' => today()->addDays(4)]);
    Reminder::create(['notify_days_before' => 365, 'title' => 'Aviso anual', 'due_date' => today()->addDays(365)] + $base);

    $summary = $this->actingAs($user)->get(route('finance.dashboard'))->assertOk()->viewData('reminderSummary');
    expect($summary['pending_total'])->toBe(12)
        ->and($summary['overdue_total'])->toBe(9)
        ->and($summary['upcoming'])->toHaveCount(8)
        ->and($summary['upcoming']->pluck('title'))->not->toContain('Dentro del plazo')
        ->and($summary['soon_total'])->toBe(2);
});

it('resolves a monthly reminder once when editing its status', function () {
    $user = User::factory()->create();
    $fields = [
        'title' => 'Aviso editable', 'reminder_type' => 'recurring_payment', 'recurrence' => 'monthly',
        'notify_days_before' => 2, 'due_date' => '2027-01-31', 'amount' => '23.85',
    ];
    $reminder = Reminder::create($fields + ['user_id' => $user->id, 'status' => 'pending']);
    $save = route('finance.reminders.update', $reminder);
    $this->actingAs($user);
    foreach (['pending', 'skipped', 'skipped'] as $status) {
        $this->put($save, $fields + ['status' => $status])->assertSessionHas('success');
    }
    expect(Reminder::count())->toBe(2)
        ->and($reminder->fresh()->status)->toBe('skipped')
        ->and(Reminder::where('status', 'pending')->sole()->due_date->toDateString())->toBe('2027-02-28');
});

it('reopens only one date while preserving independent series with identical titles', function () {
    $user = User::factory()->create();
    $fields = [
        'title' => 'Aviso compartido', 'reminder_type' => 'other', 'recurrence' => 'monthly',
        'notify_days_before' => 5, 'due_date' => '2027-01-31',
    ];
    $this->actingAs($user);
    foreach ([1, 2] as $series) {
        $item = Reminder::create($fields + ['user_id' => $user->id, 'status' => 'pending']);
        $this->post(route('finance.reminders.skip', $item))->assertSessionHas('success');
    }

    $this->get(route('finance.reminders.index', ['edit' => $item->id, 'status' => 'skipped']))
        ->assertOk()->assertSee('id="reminder-reopen-once"', false);
    $this->put(route('finance.reminders.update', $item), $fields + [
        'status' => 'pending', 'reopen_once' => '1',
    ])->assertSessionHas('success');
    expect($item->fresh()->recurrence)->toBe('none');
    $this->post(route('finance.reminders.complete', $item))->assertSessionHas('success');
    expect(Reminder::where('status', 'pending')->where('recurrence', 'monthly')
        ->whereDate('due_date', '2027-02-28')->count())->toBe(2)
        ->and(Reminder::count())->toBe(4);
});

it('creates a single expense for repeated payment submissions and reverses only that expense', function () {
    $user = User::factory()->create();
    $payment = PlannedPayment::create(flowJanuaryItem($user, 'Cuota de prueba'));
    $pay = route('finance.planned.paid', $payment);
    $this->actingAs($user)->post($pay)->assertSessionHas('success');
    $this->post($pay)->assertSessionHas('error');
    expect($user->financeMovements()->sole()->id)->toBe($payment->fresh()->movement_id)
        ->and($this->get(route('finance.dashboard'))->viewData('summary')['expenses'])->toBe(200.25);
    $this->post(route('finance.planned.revert', $payment))->assertSessionHas('success');
    expect($user->financeMovements()->count())->toBe(0)
        ->and($payment->fresh()->movement_id)->toBeNull();
});

it('keeps active rentals in the catalog but only forecasts months within their term', function () {
    $user = User::factory()->create();
    app(FinanceCatalogService::class)->ensureForUser($user);
    RentalContract::where('user_id', $user->id)->update(['is_active' => false]);
    $tenant = $user->financePeople()->create(['name' => 'Inquilino de prueba', 'type' => 'tenant', 'is_tenant' => true]);
    $contract = RentalContract::create([
        'user_id' => $user->id, 'person_id' => $tenant->id, 'room' => 'A',
        'starts_on' => '2027-01-31', 'ends_on' => '2027-02-01',
        'expected_amount' => '450.25', 'due_day' => 31, 'is_active' => true,
    ]);
    $this->actingAs($user);
    $page = fn (string $name, string $month) => $this->get(route("finance.$name", ['month' => $month]))->assertOk();
    foreach (['2026-12' => false, '2027-01' => true, '2027-02' => true, '2027-03' => false] as $month => $applies) {
        $rental = $page('san-juan.index', $month);
        $pending = $applies ? 450.25 : 0.0;
        expect($rental->viewData('rentalContracts')->contains($contract))->toBeTrue()
            ->and($rental->viewData('rentalDetailRows')->contains(fn ($row) => $row['contract']->is($contract)))->toBe($applies)
            ->and($page('dashboard', $month)->viewData('summary')['pending_expected_income'])->toBe($pending)
            ->and($page('expected-incomes.index', $month)->viewData('incomeTotals')['pending'])->toBe($pending);
    }

    $this->post(route('finance.san-juan.rentals.received', $contract), [
        'month' => '2027-01', 'amount' => '115.10', 'received_on' => '2027-01-31',
    ])->assertSessionHas('success');
    $summary = $page('dashboard', '2027-01')->viewData('summary');
    $totals = $page('expected-incomes.index', '2027-01')->viewData('incomeTotals');
    $row = $page('san-juan.index', '2027-01')->viewData('rentalDetailRows')->sole();
    expect($summary['rent_income'])->toBe(115.10)
        ->and($summary['pending_expected_income'])->toBe(335.15)
        ->and($totals['received'])->toBe(115.10)
        ->and($totals['pending'])->toBe(335.15)
        ->and($row['pending'])->toBe(335.15)
        ->and($row['expected_income']->movement_id)->toBe($user->financeMovements()->sole()->id);
});
