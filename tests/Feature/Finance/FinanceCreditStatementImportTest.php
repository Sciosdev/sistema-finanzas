<?php

use App\Models\Finance\Account;
use App\Models\Finance\Category;
use App\Models\User;
use App\Services\Finance\CreditStatementImportService;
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
