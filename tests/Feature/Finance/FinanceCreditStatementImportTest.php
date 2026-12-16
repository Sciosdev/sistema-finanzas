<?php

use App\Models\Finance\Account;
use App\Models\Finance\CardRefund;
use App\Models\Finance\Category;
use App\Models\Finance\CreditPurchase;
use App\Models\Finance\PlannedPayment;
use App\Models\User;
use App\Services\Finance\CardRefundConflict;
use App\Services\Finance\CardRefundService;
use App\Services\Finance\CreditStatementImportService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $owner = User::factory()->create();
    config(['finance.owner_email' => $owner->email]);
    Account::create(['user_id' => $owner->id, 'name' => 'Tarjeta de prueba', 'type' => 'credit', 'is_active' => true]);
    Category::create(['user_id' => $owner->id, 'name' => 'Transporte', 'type' => 'expense', 'is_active' => true]);

    $charge = [
        'date' => '2026-06-03', 'merchant' => 'Peaje de prueba', 'name' => 'Peaje de prueba',
        'amount_cents' => 1425, 'category' => 'Transporte', 'processing' => true,
    ];
    $this->batch = [
        'account' => 'Tarjeta de prueba', 'due_date' => '2026-06-26', 'expected_balance_cents' => 2850,
        'charges' => [$charge + ['time' => '09:12'], $charge + ['time' => '17:40']],
    ];
    $this->importer = app(CreditStatementImportService::class);
});

describe('bank statement closing date', function () {
    beforeEach(function () {
        $batch = $this->batch;
        $batch['due_date'] = '2031-12-29';
        foreach ($batch['charges'] as &$charge) {
            $charge['date'] = '2031-12-02';
        }
        unset($charge);
        $original = $this->importer->run($batch, 'apply');
        $this->purchase = CreditPurchase::findOrFail($original['charges'][0]['id']);
        $this->closing = [
            'account' => $batch['account'], 'due_date' => $batch['due_date'], 'expected_balance_cents' => 1525,
            'charges' => [[
                'date' => '2031-12-13', 'time' => null, 'name' => 'Impuesto de prueba', 'merchant' => 'Impuesto de prueba',
                'category' => 'Transporte', 'amount_cents' => 100, 'processing' => false,
            ]],
            'next_cycle' => [
                'due_date' => '2032-01-26', 'expected_balance_cents' => 2850,
                'moves' => [[
                    'id' => $this->purchase->id, 'date' => '2031-12-02', 'name' => 'Peaje de prueba', 'amount_cents' => 1425,
                ]],
                'charges' => [array_replace($batch['charges'][0], ['time' => '19:23'])],
            ],
        ];
    });

    it('keeps the same installment in one cycle across credits, dashboard, planned flow and projection', function (bool $enabled) {
        $this->withoutVite();
        config()->set('finance.orbita_enabled', $enabled);
        $this->travelTo(Carbon::parse('2031-12-20 12:00'));
        $this->actingAs(User::where('email', config('finance.owner_email'))->sole());

        // Dos compras por el mismo importe. Solo una cambia de corte, sin cargos adicionales.
        $batch = $this->closing;
        $batch['charges'] = $batch['next_cycle']['charges'] = [];
        $batch['expected_balance_cents'] = $batch['next_cycle']['expected_balance_cents'] = 1425;
        $id = $this->purchase->installments()->sole()->id;
        $projection = fn () => $this->get(route('finance.projection.index', ['horizonte' => 15]))
            ->assertOk()->viewData('projection');

        $checkMonths = function (bool $moved) use ($enabled, $id, $projection) {
            $december = $moved ? 14.25 : 28.5;
            $january = $moved ? 14.25 : 0.0;
            $creditPage = $this->get(route('finance.credits.index'))->assertOk();
            if ($enabled) {
                $creditPage->assertSee('data-appearance-choice="orbita"', false);
            } else {
                $creditPage->assertDontSee('data-appearance-choice="orbita"', false);
            }
            $credits = $creditPage->viewData('summary');
            expect($credits['pending'])->toBe(28.5)
                ->and($credits['current_month'])->toBe($december)
                ->and($credits['next_month'])->toBe($january);

            foreach (['2031-12' => $december, '2032-01' => $january] as $month => $amount) {
                $summary = $this->get(route('finance.dashboard', ['month' => $month]))->assertOk()->viewData('summary');
                $flow = $this->get(route('finance.planned.index', ['month' => $month]))->assertOk();
                $expectedMonth = $moved ? '2032-01' : '2031-12';
                expect($summary['pending_payments'])->toBe($amount)
                    ->and($flow->viewData('paymentTotals')['pending'])->toBe($amount)
                    ->and($flow->viewData('creditInstallments')->where('id', $id))->toHaveCount($month === $expectedMonth ? 1 : 0);
            }
            expect($projection()['summary']['total_installments'])->toBe($december);
        };

        $this->importer->run($batch, 'preview');
        $checkMonths(false);
        foreach (['apply', 'apply', 'verify'] as $mode) {
            $this->importer->run($batch, $mode);
            $checkMonths(true);
            expect($this->purchase->fresh()->installments()->sole()->id)->toBe($id);
            $this->assertDatabaseCount('finance_credit_purchases', 2);
            $this->assertDatabaseCount('finance_credit_installments', 2);
            $this->assertDatabaseCount('finance_movements', 0);
        }

        // El plan de enero también incluye la otra cuota de diciembre, ya vencida.
        $this->travelTo(Carbon::parse('2032-01-17 12:00'));
        $plan = $projection();
        $days = collect($plan['days']);
        $moved = $days->firstWhere('date', '2032-01-26')['installments'];
        $overdue = $days->first()['installments'];
        expect($plan['summary']['total_installments'])->toBe(28.5)
            ->and($plan['summary']['overdue_payments_count'])->toBe(1)
            ->and($plan['summary']['overdue_payments_total'])->toBe(14.25)
            ->and($moved)->toHaveCount(1)
            ->and($moved[0]['id'])->toBe($id)
            ->and($moved[0]['is_overdue'])->toBeFalse()
            ->and($moved[0]['amount'])->toBe(14.25)
            ->and($overdue)->toHaveCount(1)
            ->and($overdue[0]['amount'])->toBe(14.25)
            ->and($overdue[0]['is_overdue'])->toBeTrue()
            ->and($overdue[0]['id'])->not->toBe($id)
            ->and($days->pluck('installments')->flatten(1)->where('id', $id))->toHaveCount(1);
    })->with([false, true]);

    it('keeps the folio, installment, purchase date and evidence across two cycles and retries', function () {
        $original = $this->purchase->installments()->sole();
        $preview = $this->importer->run($this->closing, 'preview');
        expect($preview['before_cents'])->toBe(2850)->and($preview['after_cents'])->toBe(2850)
            ->and($preview['projected_cents'])->toBe(1525)->and($preview['next_cycle']['before_cents'])->toBe(0)
            ->and($preview['next_cycle']['projected_cents'])->toBe(2850)
            ->and($preview['next_cycle']['moves'][0]['result'])->toBe('pending');
        expect(fn () => $this->importer->run($this->closing, 'verify'))->toThrow(DomainException::class);
        expect($original->fresh()->due_date->toDateString())->toBe('2031-12-29');
        $this->assertDatabaseCount('finance_credit_purchases', 2);

        $result = $this->importer->run($this->closing, 'apply');
        $moved = $this->purchase->fresh();
        $installment = $moved->installments()->sole();
        expect($result['after_cents'])->toBe(1525)->and($result['next_cycle']['after_cents'])->toBe(2850)
            ->and($result['next_cycle']['moves'][0]['result'])->toBe('moved')
            ->and($moved->purchase_date->toDateString())->toBe('2031-12-02')
            ->and($moved->first_due_month->toDateString())->toBe('2032-01-01')
            ->and($moved->notes)->toBe($this->purchase->notes)
            ->and($installment->id)->toBe($original->id)
            ->and($installment->due_date->toDateString())->toBe('2032-01-26')
            ->and($installment->period_month->toDateString())->toBe('2032-01-01')
            ->and(CreditPurchase::findOrFail($result['charges'][0]['id'])->notes)->toContain('Hora no indicada');
        foreach (['preview', 'apply', 'verify'] as $mode) {
            $retry = $this->importer->run($this->closing, $mode);
            expect($retry['next_cycle']['moves'][0]['result'])->toBe('existing')
                ->and($retry['charges'][0]['id'])->toBe($result['charges'][0]['id'])
                ->and($retry['next_cycle']['charges'][0]['id'])->toBe($result['next_cycle']['charges'][0]['id']);
        }
        $this->assertDatabaseCount('finance_credit_purchases', 4);
        $this->assertDatabaseCount('finance_credit_installments', 4);
        $this->assertDatabaseCount('finance_movements', 0);
        $this->assertDatabaseCount('finance_card_refunds', 0);
    });

    it('rejects an inconsistent second balance and rolls back both cycles', function () {
        $this->closing['next_cycle']['expected_balance_cents']++;
        expect(fn () => $this->importer->run($this->closing, 'apply'))->toThrow(DomainException::class);
        $this->assertDatabaseCount('finance_credit_purchases', 2);
        expect($this->purchase->installments()->sole()->due_date->toDateString())->toBe('2031-12-29');
    });

    it('moves only eligible single installments and checks the exact source', function (string $case) {
        $credit = $this->purchase;
        match ($case) {
            'linked' => PlannedPayment::create([
                'user_id' => $credit->user_id, 'account_id' => $credit->account_id, 'period_month' => '2031-12-01',
                'due_date' => '2031-12-29', 'name' => 'Plan', 'amount' => 14.25, 'paid_amount' => 0,
                'status' => 'pending', 'is_credit' => true, 'credit_purchase_id' => $credit->id,
            ]),
            'paid' => $credit->installments()->update(['paid_on' => '2031-12-07']),
            'other' => $this->closing['next_cycle']['moves'][0]['id'] = 99999,
            'changed' => $this->closing['next_cycle']['moves'][0]['name'] = 'Nueva descripción',
            'source' => $this->closing['due_date'] = '2031-12-28',
            'skipped month' => $this->closing['next_cycle']['due_date'] = '2032-02-26',
            'multiple' => $credit->update(['months' => 2]),
        };
        expect(fn () => $this->importer->run($this->closing, 'apply'))->toThrow(DomainException::class);
        $this->assertDatabaseCount('finance_credit_purchases', 2);
        expect($credit->installments()->sole()->due_date->toDateString())->toBe('2031-12-29');
    })->with(['linked', 'paid', 'other', 'changed', 'source', 'skipped month', 'multiple']);

    it('supports moving only, rejects duplicate folios and ambiguous untimed charges', function () {
        $batch = $this->closing;
        $batch['next_cycle']['moves'][] = $batch['next_cycle']['moves'][0];
        expect(fn () => $this->importer->run($batch, 'apply'))->toThrow(\Illuminate\Validation\ValidationException::class);
        $batch = $this->closing;
        $batch['charges'][0] = array_replace($batch['next_cycle']['charges'][0], ['time' => null]);
        expect(fn () => $this->importer->run($batch, 'apply'))->toThrow(DomainException::class);
        $batch['charges'] = $batch['next_cycle']['charges'] = [];
        $batch['expected_balance_cents'] = $batch['next_cycle']['expected_balance_cents'] = 1425;
        expect($this->importer->run($batch, 'apply')['after_cents'])->toBe(1425)
            ->and($this->importer->run($batch, 'verify')['next_cycle']['after_cents'])->toBe(1425);
        $this->assertDatabaseCount('finance_credit_purchases', 2);
    });
});

it('keeps distinct same-day charges and reuses their folios on retries', function () {
    $preview = $this->importer->run($this->batch, 'preview');
    expect($preview['before_cents'])->toBe(0)
        ->and($preview['projected_cents'])->toBe(2850)
        ->and(array_column($preview['charges'], 'result'))->toBe(['missing', 'missing']);
    $this->assertDatabaseCount('finance_credit_purchases', 0);
    $this->assertDatabaseCount('finance_credit_installments', 0);

    $applied = $this->importer->run($this->batch, 'apply');
    $ids = array_column($applied['charges'], 'id');
    expect($applied['after_cents'])->toBe(2850)
        ->and(array_column($applied['charges'], 'result'))->toBe(['created', 'created'])
        ->and(array_unique($ids))->toHaveCount(2);

    foreach (['apply', 'verify'] as $mode) {
        $result = $this->importer->run($this->batch, $mode);
        expect(array_column($result['charges'], 'id'))->toBe($ids)
            ->and(array_column($result['charges'], 'result'))->toBe(['existing', 'existing'])
            ->and($result['after_cents'])->toBe(2850);
    }
    $this->assertDatabaseCount('finance_credit_installments', 2);
    $this->assertDatabaseCount('finance_credit_purchases', 2);
    $this->assertDatabaseCount('finance_movements', 0);
});

it('rejects an incorrect cycle balance and leaves future installments intact', function () {
    $future = $this->batch;
    $future['due_date'] = '2026-07-26';
    $future['charges'] = [array_replace($future['charges'][0], ['date' => '2026-07-01'])];
    $future['expected_balance_cents'] = 1425;
    $this->importer->run($future, 'apply');

    $incorrect = array_replace($this->batch, ['expected_balance_cents' => 2849]);
    expect(fn () => $this->importer->run($incorrect, 'apply'))->toThrow(DomainException::class);
    $this->assertDatabaseCount('finance_credit_purchases', 1);
    $this->assertDatabaseCount('finance_credit_installments', 1);

    expect($this->importer->run($this->batch, 'apply')['before_cents'])->toBe(0)
        ->and($this->importer->run($future, 'verify')['after_cents'])->toBe(1425);
});

it('applies a documented reversal to the cycle and preserves the original payment on retries', function () {
    $sourceData = [
        'user_id' => User::sole()->id, 'account_id' => Account::sole()->id,
        'category_id' => Category::sole()->id, 'purchase_date' => '2026-05-28',
        'name' => 'Tienda de prueba', 'notes' => 'Tienda de prueba. Operación del 28/05 a las 00:09.',
        'months' => 1, 'first_due_month' => '2026-05-01', 'status' => 'paid',
    ];
    // The purchase that settled and the cancelled authorization share merchant and time.
    foreach ([33.70, 2.00] as $amount) {
        $source = CreditPurchase::create($sourceData + ['total_amount' => $amount]);
        $source->installments()->create([
            'user_id' => $source->user_id, 'period_month' => '2026-05-01', 'due_date' => '2026-05-29',
            'installment_number' => 1, 'amount' => $amount, 'paid_amount' => $amount,
            'status' => 'paid', 'paid_on' => '2026-05-29',
        ]);
    }
    $batch = $this->batch;
    $batch['refunds'] = [[
        'reference' => 'cancelacion-ejemplo-1', 'date' => '2026-06-08', 'amount_cents' => 200,
        'description' => 'Autorización cancelada', 'notes' => 'La autorización figura tachada.',
        'purchase' => ['date' => '2026-05-28', 'time' => '00:09', 'merchant' => 'Tienda de prueba', 'amount_cents' => 200],
    ]];
    $batch['expected_balance_cents'] = 2650;
    $preview = $this->importer->run($batch, 'preview');
    expect($preview['refunds'][0]['result'])->toBe('missing')
        ->and($preview['refunds'][0]['original_credit_id'])->toBe($source->id)
        ->and($preview['after_cents'])->toBe(0)->and(CardRefund::count())->toBe(0);

    $applied = $this->importer->run($batch, 'apply');
    $receipt = $applied['refunds'][0];
    expect($receipt['result'])->toBe('created')->and($applied['after_cents'])->toBe(2650);
    foreach (['apply', 'verify'] as $mode) {
        $retry = $this->importer->run($batch, $mode);
        expect($retry['refunds'][0])->toBe(array_replace($receipt, ['result' => 'existing']))
            ->and($retry['after_cents'])->toBe(2650);
    }
    $this->assertDatabaseCount('finance_card_refunds', 1);
    $this->assertDatabaseCount('finance_movements', 0);
    expect(CardRefund::sole()->reference_credit_purchase_id)->toBe($source->id)
        ->and($source->installments()->sole()->paid_amount)->toBe('2.00')
        ->and((float) CardRefund::sole()->allocations()->sum('amount_applied'))->toBe(2.0);

    $changed = $batch;
    $changed['refunds'][0]['notes'] = 'Una evidencia distinta';
    expect(fn () => $this->importer->run($changed, 'verify'))->toThrow(DomainException::class);
    $changed = $batch;
    $changed['refunds'][0]['reference'] = 'otra-referencia';
    expect(fn () => $this->importer->run($changed, 'apply'))->toThrow(DomainException::class);
    $this->assertDatabaseCount('finance_card_refunds', 1);
});

it('accepts a standalone card refund only when the expected net balance matches', function () {
    $this->importer->run($this->batch, 'apply');
    $batch = $this->batch;
    $batch['charges'] = [];
    $batch['refunds'] = [[
        'reference' => 'abono-de-tarjeta-1', 'date' => '2026-06-11', 'amount_cents' => 100,
        'description' => 'Devolución de tarjeta', 'notes' => 'Folio del banco en el estado de cuenta.',
    ]];
    expect(fn () => $this->importer->run($batch, 'apply'))->toThrow(DomainException::class);
    $this->assertDatabaseCount('finance_card_refunds', 0);
    $batch['expected_balance_cents'] -= 100;
    expect(fn () => $this->importer->run($batch, 'verify'))->toThrow(DomainException::class);
    expect($this->importer->run($batch, 'apply')['after_cents'])->toBe(2750);
    expect($this->importer->run($batch, 'verify')['refunds'][0]['original_credit_id'])->toBeNull();
    $this->assertDatabaseCount('finance_movements', 0);
    $this->assertDatabaseCount('finance_card_refunds', 1);
});

it('recognizes a matching manual refund before applying anything a second time', function () {
    $this->importer->run($this->batch, 'apply');
    app(CardRefundService::class)->create(User::sole(), Account::sole(), Carbon::parse('2026-06-10'),
        Carbon::parse('2026-06-01'), 1, 'Reintegro manual', 'Folio de ejemplo', 'manual-ejemplo');
    $batch = $this->batch;
    $batch['charges'] = [];
    $batch['refunds'] = [['date' => '2026-06-10', 'reference' => 'folio-ejemplo', 'amount_cents' => 100,
        'description' => 'Reintegro manual', 'notes' => 'Folio de ejemplo']];
    $batch['expected_balance_cents'] = 2650;
    expect(fn () => $this->importer->run($batch, 'apply'))->toThrow(DomainException::class);
    $this->assertDatabaseCount('finance_card_refunds', 1);
});

it('rolls back new purchases when a refund in the batch conflicts with a linked installment', function () {
    $this->importer->run($this->batch, 'apply');
    $credit = CreditPurchase::orderBy('id')->firstOrFail();
    PlannedPayment::create([
        'user_id' => $credit->user_id, 'account_id' => $credit->account_id, 'period_month' => '2026-06-01',
        'due_date' => '2026-06-26', 'name' => 'Plan de prueba', 'amount' => 14.25, 'paid_amount' => 0,
        'status' => 'pending', 'is_credit' => true, 'credit_purchase_id' => $credit->id,
        'credit_installment_id' => $credit->installments()->sole()->id,
    ]);
    $batch = $this->batch;
    $batch['charges'] = [array_replace($batch['charges'][0], ['date' => '2026-06-04'])];
    $batch['refunds'] = [['date' => '2026-06-10', 'reference' => 'folio-ejemplo', 'amount_cents' => 100,
        'description' => 'Reintegro', 'notes' => 'Referencia de prueba']];
    $batch['expected_balance_cents'] = 4175;
    expect(fn () => $this->importer->run($batch, 'apply'))->toThrow(CardRefundConflict::class);
    $this->assertDatabaseCount('finance_credit_purchases', 2);
    $this->assertDatabaseCount('finance_card_refunds', 0);
});
