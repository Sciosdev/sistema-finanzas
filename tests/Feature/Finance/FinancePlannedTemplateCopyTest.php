<?php

use App\Models\Finance\CreditPurchase;
use App\Models\Finance\PlannedPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function templatePayment(User $user, string $name, array $attributes = []): PlannedPayment
{
    return PlannedPayment::create($attributes + [
        'user_id' => $user->id,
        'period_month' => '2026-11-01',
        'due_date' => '2026-11-15',
        'name' => $name,
        'amount' => 150,
        'status' => 'pending',
    ]);
}

function linkedTemplatePayment(User $user): PlannedPayment
{
    $credit = CreditPurchase::create([
        'user_id' => $user->id,
        'name' => 'Equipo de prueba',
        'purchase_date' => '2026-10-15',
        'total_amount' => 300,
        'months' => 2,
        'first_due_month' => '2026-11-01',
    ]);
    $installment = $credit->installments()->create([
        'user_id' => $user->id,
        'period_month' => '2026-11-01',
        'due_date' => '2026-11-15',
        'installment_number' => 1,
        'amount' => 150,
        'status' => 'pending',
    ]);

    return templatePayment($user, 'Pago enlazado al equipo', [
        'credit_purchase_id' => $credit->id,
        'credit_installment_id' => $installment->id,
    ]);
}

function templateMonths(): array
{
    return ['source_month' => '2026-11', 'target_month' => '2026-12'];
}

it('reviews eligible source payments without selecting them automatically', function () {
    $user = User::factory()->create();
    templatePayment($user, 'Factura vigente');
    templatePayment($user, 'Suscripción suspendida', ['status' => 'skipped']);
    templatePayment(User::factory()->create(), 'Pago de otra persona');
    linkedTemplatePayment($user);

    $response = $this->actingAs($user)
        ->get(route('finance.planned.copy-preview', templateMonths()))
        ->assertOk()
        ->assertSee('Factura vigente')
        ->assertDontSee('Suscripción suspendida')
        ->assertDontSee('Pago de otra persona')
        ->assertDontSee('Pago enlazado al equipo');

    preg_match_all('/<input\b[^>]*\bname="selected\[\]"[^>]*>/i', $response->getContent(), $matches);

    expect($matches[0])->toHaveCount(1);
    foreach ($matches[0] as $checkbox) {
        expect($checkbox)->not->toMatch('/\schecked\b/i');
    }
});

it('copies only selected payments with the reviewed amounts and dates', function () {
    $user = User::factory()->create();
    $paid = templatePayment($user, 'Internet mensual', [
        'status' => 'paid',
        'paid_amount' => 150,
        'paid_on' => '2026-11-15',
    ]);
    $withoutDate = templatePayment($user, 'Mantenimiento mensual');
    $oneOff = templatePayment($user, 'Una reparación');
    templatePayment($user, 'Suscripción suspendida', ['status' => 'skipped']);

    $this->actingAs($user)
        ->post(route('finance.planned.copy'), templateMonths() + [
            'reviewed' => 1,
            'selected' => [$paid->id, $withoutDate->id],
            'drafts' => [
                $paid->id => ['amount' => '198.50', 'due_date' => '2026-12-19'],
                $withoutDate->id => ['due_date' => null],
                $oneOff->id => ['amount' => 'importe sin revisar', 'due_date' => 'fecha sin revisar'],
            ],
        ])
        ->assertRedirect(route('finance.planned.index', ['month' => '2026-12']));

    $copies = PlannedPayment::where('user_id', $user->id)->whereDate('period_month', '2026-12-01')->get()->keyBy('name');

    expect($copies->keys()->sort()->values()->all())->toBe(['Internet mensual', 'Mantenimiento mensual'])
        ->and($copies['Internet mensual']->amount)->toBe('198.50')
        ->and($copies['Internet mensual']->due_date->toDateString())->toBe('2026-12-19')
        ->and($copies['Internet mensual']->status)->toBe('pending')
        ->and($copies['Internet mensual']->paid_amount)->toBe('0.00')
        ->and($copies['Internet mensual']->paid_on)->toBeNull()
        ->and($copies['Mantenimiento mensual']->amount)->toBe('150.00')
        ->and($copies['Mantenimiento mensual']->due_date)->toBeNull();

    $paid->refresh();

    expect($paid->amount)->toBe('150.00')
        ->and($paid->due_date->toDateString())->toBe('2026-11-15')
        ->and($paid->status)->toBe('paid');
});

it('leaves a destination payment created after the review untouched', function () {
    $user = User::factory()->create();
    $source = templatePayment($user, 'Internet mensual');

    $this->actingAs($user)->get(route('finance.planned.copy-preview', templateMonths()))->assertOk();

    $existing = templatePayment($user, $source->name, [
        'period_month' => '2026-12-01',
        'due_date' => '2026-12-20',
        'amount' => 325,
    ]);

    $this->post(route('finance.planned.copy'), templateMonths() + [
        'reviewed' => 1,
        'selected' => [$source->id],
        'drafts' => [$source->id => ['amount' => '200.00', 'due_date' => '2026-12-17']],
    ])->assertRedirect(route('finance.planned.index', ['month' => '2026-12']));

    $destination = PlannedPayment::where('user_id', $user->id)->whereDate('period_month', '2026-12-01')->sole();

    expect($destination->id)->toBe($existing->id)
        ->and($destination->amount)->toBe('325.00')
        ->and($destination->due_date->toDateString())->toBe('2026-12-20');
});

it('rejects invalid payment selections without copying the valid rows', function (string $invalidRow) {
    $user = User::factory()->create();
    $payment = templatePayment($user, 'Internet mensual');
    $invalid = match ($invalidRow) {
        'otra cuenta' => templatePayment(User::factory()->create(), 'Pago de otra persona'),
        'otro mes' => templatePayment($user, 'Pago de octubre', ['period_month' => '2026-10-01']),
        'ligado a crédito' => linkedTemplatePayment($user),
        'omitido' => templatePayment($user, 'Suscripción suspendida', ['status' => 'skipped']),
    };

    $this->actingAs($user)
        ->from(route('finance.planned.copy-preview', templateMonths()))
        ->post(route('finance.planned.copy'), templateMonths() + [
            'reviewed' => 1,
            'selected' => [$payment->id, $invalid->id],
        ])
        ->assertSessionHasErrors('selected');

    expect(PlannedPayment::where('user_id', $user->id)->whereDate('period_month', '2026-12-01')->exists())->toBeFalse();
})->with(['otra cuenta', 'otro mes', 'ligado a crédito', 'omitido']);

it('honors later omissions and subsequent resumptions when copying an older plan', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    foreach (['Cancelado', 'Reactivado', 'Servicios', 'Omitido desde origen'] as $name) {
        templatePayment($user, $name, ['status' => $name === 'Omitido desde origen' ? 'skipped' : 'paid']);
    }
    foreach (['Cancelado', 'Reactivado'] as $name) {
        templatePayment($user, $name, ['period_month' => '2026-12-01', 'status' => 'skipped']);
    }
    templatePayment($other, 'Servicios', ['period_month' => '2026-12-01', 'status' => 'skipped']);
    templatePayment($user, 'Reactivado', ['period_month' => '2027-01-01', 'status' => 'paid']);
    $months = ['source_month' => '2026-11', 'target_month' => '2027-02'];

    $this->actingAs($user)->get(route('finance.planned.copy-preview', $months))
        ->assertOk()->assertSee('Reactivado')->assertSee('Servicios')
        ->assertDontSee('Cancelado')->assertDontSee('Omitido desde origen');

    $this->post(route('finance.planned.copy'), $months)->assertSessionHas('success');
    $copies = PlannedPayment::where('user_id', $user->id)->whereDate('period_month', '2027-02-01');
    expect($copies->orderBy('name')->pluck('name')->all())->toBe(['Reactivado', 'Servicios']);
});

it('requires an explicit selection when confirming a reviewed template', function () {
    $user = User::factory()->create();
    $payment = templatePayment($user, 'Internet mensual');

    $this->actingAs($user)
        ->from(route('finance.planned.copy-preview', templateMonths()))
        ->post(route('finance.planned.copy'), templateMonths() + [
            'reviewed' => 1,
            'drafts' => [$payment->id => ['amount' => '150.00', 'due_date' => '2026-12-15']],
        ])
        ->assertSessionHasErrors('selected');

    expect(PlannedPayment::where('user_id', $user->id)->whereDate('period_month', '2026-12-01')->exists())->toBeFalse();
});
