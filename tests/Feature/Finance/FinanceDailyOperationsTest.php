<?php

use App\Models\Finance\SpendingLimit;
use App\Models\User;
use App\Services\Finance\FinanceSpendingLimitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 12, 15)->setTime(12, 0));
    config()->set('finance.orbita_enabled', true);
});

function dailyOperationsDom(TestResponse $response): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML($response->assertOk()->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

it('keeps the budgets and their counted expenses together when merging categories', function () {
    $user = User::factory()->create();
    $target = $user->financeCategories()->create(['name' => 'Material', 'type' => 'expense']);
    $source = $user->financeCategories()->create(['name' => 'Materiales', 'type' => 'expense']);
    $limit = SpendingLimit::create([
        'user_id' => $user->id, 'category_id' => $source->id, 'period_type' => 'monthly',
        'limit_amount' => '120.50', 'warning_threshold_percent' => 75, 'notes' => 'Tope de prueba',
    ]);
    $archived = SpendingLimit::create([
        'user_id' => $user->id, 'category_id' => $source->id,
        'period_type' => 'weekly', 'limit_amount' => 60, 'is_active' => false,
    ]);
    foreach ([$source->id => '12.95', $target->id => '30.05'] as $categoryId => $amount) {
        $user->financeMovements()->create([
            'category_id' => $categoryId, 'happened_on' => '2026-12-14',
            'movement_type' => 'expense', 'description' => 'Compra de prueba', 'amount' => $amount,
        ]);
    }

    $this->actingAs($user)->post(route('finance.categories.merge', $target), [
        'source_category_ids' => [$source->id], 'confirm_merge' => '1',
    ])->assertRedirect()->assertSessionHas('success');

    $analysis = app(FinanceSpendingLimitService::class)->analyze($user, 7, ['available' => ['safe_today' => 300]]);
    expect($source->refresh()->is_active)->toBeFalse()
        ->and($user->financeMovements()->where('category_id', $target->id)->count())->toBe(2)
        ->and($archived->refresh()->category_id)->toBe($target->id)
        ->and($archived->is_active)->toBeFalse()
        ->and($analysis['limits'])->toHaveCount(1)
        ->and($analysis['limits'][0])->toMatchArray([
            'id' => $limit->id, 'category_id' => $target->id, 'period_type' => 'monthly',
            'limit_amount' => 120.50, 'spent_amount' => 43.0, 'remaining_amount' => 77.50,
            'warning_threshold_percent' => 75.0, 'notes' => 'Tope de prueba',
        ]);
});

it('deactivates a category referenced only by a spending limit without cascading its deletion', function () {
    $user = User::factory()->create();
    $category = $user->financeCategories()->create(['name' => 'Papelería', 'type' => 'expense']);
    $limit = SpendingLimit::create([
        'user_id' => $user->id, 'category_id' => $category->id, 'period_type' => 'daily', 'limit_amount' => '25.15',
    ]);

    $this->actingAs($user)->delete(route('finance.categories.destroy', $category))
        ->assertRedirect()->assertSessionHas('success');

    expect($category->fresh()?->is_active)->toBeFalse()
        ->and($limit->fresh()?->category_id)->toBe($category->id)
        ->and($limit->fresh()->limit_amount)->toBe('25.15');
});

it('scopes both sides of a merge and the account editor to the signed in user', function (bool $owner) {
    $user = User::factory()->create();
    $other = User::factory()->create();
    makeFinanceOwner($owner ? $user : $other);
    $foreignAccount = $other->financeAccounts()->create(['name' => 'Caja externa', 'type' => 'cash']);
    $foreign = $other->financeCategories()->create(['name' => 'Papelería', 'type' => 'expense']);
    $source = $user->financeCategories()->create(['name' => 'Papelería', 'type' => 'expense']);
    $target = $user->financeCategories()->create(['name' => 'Papelerías', 'type' => 'expense']);

    $this->actingAs($user)->put(route('finance.accounts.update', $foreignAccount), [
        'type' => 'cash', 'name' => 'Cambio no permitido',
    ])->assertForbidden();
    $this->post(route('finance.categories.merge', $foreign), [
        'source_category_ids' => [$source->id], 'confirm_merge' => '1',
    ])->assertForbidden();
    $this->post(route('finance.categories.merge', $target), [
        'source_category_ids' => [$source->id, $foreign->id], 'confirm_merge' => '1',
    ])->assertRedirect()->assertSessionHas('error');

    expect($foreignAccount->refresh()->name)->toBe('Caja externa')
        ->and($source->refresh()->is_active)->toBeTrue()
        ->and($foreign->refresh()->is_active)->toBeTrue();
})->with(['owner' => [true], 'member' => [false]]);

it('keeps inactive references selected only when editing their historical movement', function () {
    $user = User::factory()->create();
    $account = $user->financeAccounts()->create(['name' => 'Caja anterior', 'type' => 'cash', 'is_active' => false]);
    $category = $user->financeCategories()->create(['name' => 'Viaje anterior', 'type' => 'expense', 'is_active' => false]);
    $person = $user->financePeople()->create(['name' => 'Contacto anterior', 'is_active' => false]);
    $references = ['account_id' => $account->id, 'category_id' => $category->id, 'person_id' => $person->id];
    $fields = ['happened_on' => '2026-12-10', 'movement_type' => 'expense', 'description' => 'Pasaje'];
    $movement = $user->financeMovements()->create($references + $fields + ['amount' => 90]);

    $this->actingAs($user);
    $new = dailyOperationsDom($this->get(route('finance.movements.index')));
    $edit = dailyOperationsDom($this->get(route('finance.movements.edit', $movement)));
    $submitted = [];
    foreach ($references as $field => $id) {
        $selector = "//form[@data-movement-form]//select[@name='$field']/option";
        expect($new->query($selector."[@value='$id']")->length)->toBe(0);
        $submitted[$field] = $edit->evaluate("string({$selector}[@selected and not(@disabled)]/@value)");
        expect($submitted[$field])->toBe((string) $id);
    }

    $this->put(route('finance.movements.update', $movement), $submitted + $fields + ['amount' => '91.75'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($movement->refresh()->only(array_keys($references)))->toBe($references)
        ->and($movement->amount)->toBe('91.75');
});

it('carries one capture through filtered editing, suggested balances and a reconciled cut', function (bool $dashboard, bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $user = User::factory()->create();
    $cash = $user->financeAccounts()->create(['name' => 'Caja diaria', 'type' => 'cash', 'opening_balance' => 500]);
    $card = $user->financeAccounts()->create(['name' => 'Tarjeta diaria', 'type' => 'card', 'opening_balance' => '90.50']);
    $month = ['month' => '2026-12'];
    $summaryUrl = route('finance.dashboard', $month);
    $cutsUrl = route('finance.cuts.index', $month);
    $source = $dashboard ? $summaryUrl : route('finance.movements.index', $month);
    $this->actingAs($user)->post(route('finance.cuts.store'), [
        'cut_date' => '2026-12-14', 'balances' => [$cash->id => '500.00', $card->id => '90.50'],
    ])->assertSessionHasNoErrors()->assertRedirect();

    $capture = dailyOperationsDom($this->get($source));
    expect($capture->query('//form[@data-movement-form]')->length)->toBe(1);
    $payload = [
        'happened_on' => '2026-12-15', 'movement_type' => 'expense',
        'description' => 'Pasaje local', 'account_id' => $cash->id,
    ];
    $this->from($source)->post(route('finance.movements.store'), $payload + ['amount' => '42.35'])
        ->assertSessionHasNoErrors()->assertRedirect($source);
    $movement = $user->financeMovements()->sole();

    // Sigue el enlace que generó la lista y utiliza el retorno del formulario.
    $filtered = route('finance.movements.index', [
        'account_id' => $cash->id, 'month' => '2026-12', 'per_page' => 50, 'q' => 'Pasaje', 'type' => 'expense',
    ]);
    $list = $this->get($filtered)->assertOk();
    expect($list->viewData('filterTotals')['expense'])->toBe(42.35);
    $editUrl = route('finance.movements.edit', $movement);
    $href = dailyOperationsDom($list)->evaluate("string(//a[starts-with(@href, '$editUrl')]/@href)");
    expect($href)->not->toBeEmpty();
    $edit = dailyOperationsDom($this->get($href));
    $returnTo = $edit->evaluate('string(//form[@data-movement-form]//input[@name="return_to"]/@value)');
    $this->put(route('finance.movements.update', $movement), $payload + [
        'amount' => '47.49', 'return_to' => $returnTo,
    ])->assertSessionHasNoErrors()->assertRedirect($filtered);
    $updated = $this->get($filtered)->assertOk();
    expect($updated->viewData('movements')->total())->toBe(1)
        ->and($updated->viewData('filterTotals')['expense'])->toBe(47.49);

    $report = $this->get($summaryUrl)->assertOk();
    $cuts = $this->get($cutsUrl)->assertOk();
    $suggested = $cuts->viewData('suggestedBalances');
    expect($report->viewData('summary')['expenses'])->toBe(47.49)
        ->and($report->viewData('availableTotal'))->toBe(543.01)
        ->and($report->viewData('suggestedBalances'))->toBe($suggested)
        ->and($suggested[$cash->id])->toBe(452.51)
        ->and($suggested[$card->id])->toBe(90.50);

    // Dos diferencias opuestas de cinco centavos cuadran en el total.
    $cutSource = $dashboard ? $summaryUrl : $cutsUrl;
    $this->from($cutSource)->post(route('finance.cuts.store'), [
        'cut_date' => '2026-12-15', 'balances' => [$cash->id => '452.46', $card->id => '90.55'],
    ])->assertSessionHasNoErrors()->assertRedirect($cutSource);
    $cut = $user->financeDailyCuts()->whereDate('cut_date', '2026-12-15')->sole();
    $accounts = $this->get($cutsUrl)->assertOk()->viewData('reconciliations')[$cut->id];
    $latest = $this->get($summaryUrl)->assertOk()->viewData('summary');
    expect($user->financeMovements()->sole()->id)->toBe($movement->id)
        ->and($accounts[$cash->id]['difference'])->toBe(-0.05)
        ->and($accounts[$card->id]['difference'])->toBe(0.05)
        ->and($latest['latest_cut']->id)->toBe($cut->id)
        ->and($latest['real_total'])->toBe(543.01)
        ->and($latest['difference'])->toBe(0.0)
        ->and($latest['expected_leftover'])->toBe(-47.49);
})->with(['summary' => [true], 'dedicated screens' => [false]])
    ->with(['classic only' => [false], 'appearance picker' => [true]]);
