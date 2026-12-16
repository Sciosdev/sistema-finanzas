<?php

use App\Models\Finance\Account;
use App\Models\Finance\CreditOption;
use App\Models\Finance\CreditPurchase;
use App\Models\Finance\PlannedPayment;
use App\Models\User;
use App\Services\Finance\FinanceCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2027, 2, 4)->setTime(12, 0));
    $this->actor = User::factory()->create();
    app(FinanceCatalogService::class)->ensureForUser($this->actor);
    $accounts = Account::where('user_id', $this->actor->id)->get()->keyBy('name');
    $this->cash = $accounts['Efectivo'];
    $this->cash->update(['opening_balance' => 1000]);
    $this->card = $accounts['NU'];
    $this->card->update(['credit_limit' => 2000, 'payment_day' => null, 'statement_day' => null]);
    $this->obligation = PlannedPayment::create([
        'user_id' => $this->actor->id, 'name' => 'Compra del taller', 'amount' => '501.11',
        'period_month' => '2027-02-01', 'due_date' => '2027-02-09', 'status' => 'pending',
    ]);
    $this->actingAs($this->actor);
});

it('reconciles the planned purchase and its first installment across all four screens', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $planner = fn () => $this->get(route('finance.projection.index'))->assertOk()->viewData('projection');
    $before = $planner();
    expect($before['summary']['total_payments'])->toBe(501.11)
        ->and($before['summary']['end_balance_safe'])->toBe(498.89);

    $this->post(route('finance.planned.credit-new', $this->obligation), [
        'account_id' => $this->card->id, 'months' => 2,
    ])->assertSessionHas('success');
    $credit = $this->obligation->fresh()->creditPurchase;
    $first = $credit->installments()->where('installment_number', 1)->sole();
    expect($this->actor->financeMovements()->count())->toBe(0);

    $reconcile = function (float $cash, float $due, float $line) use ($planner) {
        $credits = $this->get(route('finance.credits.index'))->assertOk();
        $summary = $this->get(route('finance.dashboard'))->assertOk()->viewData('summary');
        $flow = $this->get(route('finance.planned.index'))->assertOk()->viewData('paymentTotals');
        $plan = $planner();

        expect($credits->viewData('availableCash'))->toBe($cash)
            ->and($credits->viewData('creditLineSummary')['available'])->toBe($line)
            ->and($credits->viewData('summary')['current_month'])->toBe($due)
            ->and($credits->viewData('summary')['next_month'])->toBe(250.55)
            ->and($summary['pending_payments'])->toBe($due)
            ->and($flow['pending'])->toBe($due)
            ->and($plan['meta']['starting_balance'])->toBe($cash)
            ->and($plan['summary']['total_payments'])->toBe(0.0)
            ->and($plan['summary']['total_installments'])->toBe($due)
            ->and($plan['summary']['end_balance_safe'])->toBe(749.44);
    };

    $reconcile(1000.0, 250.56, 1498.89);
    $this->post(route('finance.credits.installments.paid', $first), [
        'payment_account_id' => $this->cash->id,
    ])->assertSessionHas('success');
    $reconcile(749.44, 0.0, 1749.45);
    expect($this->actor->financeMovements()->sole()->id)->toBe($first->fresh()->movement_id)
        ->and($this->obligation->fresh()->movement_id)->toBeNull();
})->with([false, true]);

it('keeps a single debt when the planned credit submission is replayed', function () {
    $create = route('finance.planned.credit-new', $this->obligation);
    $payload = ['account_id' => $this->card->id, 'months' => 2];
    $this->post($create, $payload)->assertSessionHas('success');
    $original = $this->obligation->fresh()->credit_purchase_id;
    $this->post($create, $payload)->assertRedirect();
    $this->post(route('finance.planned.credit-paid', $this->obligation), [
        'account_id' => $this->card->id,
    ])->assertRedirect();

    expect(CreditPurchase::where('user_id', $this->actor->id)->sole()->id)->toBe($original)
        ->and($this->obligation->fresh()->credit_purchase_id)->toBe($original)
        ->and($this->actor->financeMovements()->count())->toBe(0);
});

it('keeps the same base projection and never writes financial records when simulating through the page', function () {
    CreditOption::create([
        'user_id' => $this->actor->id, 'name' => 'Opción del taller', 'available_amount' => 1000,
        'cost_type' => 'fixed_fee', 'fixed_fee' => '31.45', 'term_months' => 2,
        'payment_day' => 16, 'is_active' => true,
    ]);
    $url = route('finance.credit-simulation.simulate', [
        'amount' => 600, 'horizon_days' => 15, 'strategy' => 'balanced',
    ]);

    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $base = $this->get(route('finance.projection.index'))->assertOk()->viewData('projection');
        foreach ([false, true] as $enabled) {
            config()->set('finance.orbita_enabled', $enabled);
            $page = $this->followingRedirects()->get($url)->assertOk();
            $option = collect($page->viewData('creditSimulation')['options'])->sole();
            expect($page->viewData('projection'))->toEqual($base)
                ->and($option['repayment_total'])->toBe(631.45)
                ->and(array_column($option['installments'], 'amount'))->toBe([315.73, 315.72])
                ->and($option['simulation']['end_safe'])->toBe(783.16);
        }
        $writes = collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) =>
            preg_match('/^\s*(insert|update|delete|replace)\b.*finance_/i', $sql));
        expect($writes)->toBeEmpty();
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

it('exposes the same effective schedule in the fragment and full view and isolates both from another owner', function () {
    $this->post(route('finance.planned.credit-new', $this->obligation), [
        'account_id' => $this->card->id, 'months' => 2,
    ])->assertSessionHas('success');
    $credit = $this->obligation->fresh()->creditPurchase;
    $details = route('finance.credits.details', $credit);
    $fallback = route('finance.credits.index', ['credit' => $credit->id]);
    $form = 'id="credit-form-'.$credit->id.'"';

    foreach ([false, true] as $enabled) {
        config()->set('finance.orbita_enabled', $enabled);
        $fragment = $this->get($details)->assertOk()->assertSee($form, false)
            ->assertHeader('X-Finance-Credit-Details', (string) $credit->id);
        $full = $this->get($fallback)->assertOk()->assertSee($form, false);
        expect($full->viewData('expandedCreditId'))->toBe($credit->id)
            ->and($full->viewData('creditSchedules')[$credit->id]['effective'])
            ->toBe($fragment->viewData('creditSchedules')[$credit->id]['effective']);
    }

    $this->actingAs(makeFinanceOwner(User::factory()->create()));
    $this->get($details)->assertForbidden();
    $other = $this->get($fallback)->assertOk()->assertDontSee($form, false)->assertDontSee($credit->name);
    expect($other->viewData('expandedCreditId'))->toBeNull();
});
