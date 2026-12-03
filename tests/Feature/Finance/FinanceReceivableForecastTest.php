<?php

use App\Models\Finance\ExpectedIncome;
use App\Models\Finance\PlannerSetting;
use App\Models\User;
use App\Services\Finance\ExpectedIncomePaymentService;
use App\Services\Finance\FinanceDecisionPlanService;
use App\Services\Finance\FinancePeriodPlanService;
use App\Services\Finance\FinanceProjectionService;
use App\Services\Finance\FinanceSummaryService;
use App\Services\Finance\FinanceSurvivalBudgetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

it('keeps debt collections as real income while excluding the outstanding debt from budgets', function () {
    $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
    $user = User::factory()->create();
    $december = ['user_id' => $user->id, 'period_month' => '2026-12-01', 'status' => 'pending'];
    $debt = ExpectedIncome::create($december + [
        'name' => 'Adeudo anterior', 'due_date' => '2026-11-30',
        'amount' => 10000, 'exclude_from_forecast' => true,
    ]);
    ExpectedIncome::create($december + [
        'name' => 'Por cobrar', 'due_date' => '2026-12-04',
        'amount' => 3000, 'exclude_from_forecast' => true,
    ]);
    ExpectedIncome::create($december + [
        'name' => 'Quincena', 'due_date' => '2026-12-15', 'amount' => 4500,
    ]);
    PlannerSetting::create(['user_id' => $user->id, 'count_overdue_income' => true]);
    app(ExpectedIncomePaymentService::class)->createMovementAndPayment($debt, today(), 250);

    $summary = app(FinanceSummaryService::class)->monthSummary($user, '2026-12');
    $projection = app(FinanceProjectionService::class)->project($user, 30);
    $decision = app(FinanceDecisionPlanService::class)->build($user, 30);
    $budget = app(FinanceSurvivalBudgetService::class)->build($user, 30);

    expect($debt->fresh()->received_amount)->toBe('250.00')
        ->and($summary['income'])->toBe(250.0)
        ->and($summary['pending_expected_income'])->toBe(4500.0)
        ->and($summary['projected_total_income'])->toBe(4750.0)
        ->and($projection['summary']['total_incomes'])->toBe(4500.0)
        ->and($decision['current_window']['next_income_date'])->toBe('2026-12-15')
        ->and($budget['window']['next_income_date'])->toBe('2026-12-15');

    $this->actingAs($user)->get(route('finance.expected-incomes.index', ['month' => '2026-12']))
        ->assertOk()->assertSee('Adeudo anterior')->assertSee('Fuera del pronóstico')
        ->assertViewHas('incomeTotals', [
            'expected' => 4750.0, 'received' => 250.0, 'pending' => 4500.0, 'excluded' => 12750.0,
        ]);
});

it('extends the monthly plan to the first included income of the following month', function () {
    $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
    $user = User::factory()->create();
    $january = ['user_id' => $user->id, 'period_month' => '2027-01-01', 'status' => 'pending'];
    ExpectedIncome::create($january + [
        'name' => 'Adeudo', 'due_date' => '2027-01-02', 'amount' => 1000, 'exclude_from_forecast' => true,
    ]);
    ExpectedIncome::create($january + [
        'name' => 'Trabajo', 'due_date' => '2027-01-15', 'amount' => 4500,
    ]);

    $plan = app(FinancePeriodPlanService::class)->build($user);
    expect($plan['meta']['next_month_first_income_date'])->toBe('2027-01-15');
});
