<?php

use App\Models\Finance\Account;
use App\Models\User;
use App\Services\Finance\FinanceCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config()->set('finance.owner_email', 'owner@example.test');
});

// Órbita y Clásico comparten HTML. La elección de la pestaña ocurre en el navegador.
dataset('finance summary modes', ['classic only' => [false], 'appearance picker' => [true]]);

function financeSummaryDom(TestResponse $response): DOMXPath
{
    $response->assertOk()->assertViewIs('finance.dashboard');
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);
    expect($xpath->query('//*[@id="financeDashboardGrid"]')->length)->toBe(1);

    return $xpath;
}

function financeSummaryIndicators(): array
{
    return [
        'income-real' => 'Ingresos reales',
        'projected-income' => 'Ingresos proyectados',
        'expenses-real' => 'Egresos reales',
        'expected-leftover' => 'Saldo proyectado antes de obligaciones',
        'real-total-cut' => 'Saldo real del corte',
        'cut-difference' => 'Diferencia de conciliación',
        'amount-missing' => 'Saldo disponible después de obligaciones',
        'san-juan-expenses' => 'Egresos San Juan',
        'san-juan-profit' => 'Utilidad San Juan',
    ];
}

it('renders all 28 distinct summary widgets once when every conditional card applies', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $owner = makeFinanceOwner(User::factory()->create());
    app(FinanceCatalogService::class)->ensureForUser($owner);
    Account::where('user_id', $owner->id)->where('name', 'NU')->firstOrFail()->update(['credit_limit' => 10000]);

    $xpath = financeSummaryDom($this->actingAs($owner)->get(route('finance.dashboard', [
        'month' => '2026-11', 'detail' => 'income-real',
    ])));
    $ids = [];
    foreach ($xpath->query('//*[@id="financeDashboardGrid"]/*[@data-dashboard-widget]') as $widget) {
        $ids[] = $widget->getAttribute('data-dashboard-widget');
    }

    expect($xpath->query('//*[@data-dashboard-widget]')->length)->toBe(28);
    $this->assertEqualsCanonicalizing([
        ...array_keys(financeSummaryIndicators()),
        'credit-available', 'pending-summary', 'savings-rate', 'month-comparison', 'indicator-detail',
        'payment-obligations-summary', 'security-backups', 'upcoming-reminders', 'cut-balances',
        'next-expected-incomes', 'next-payments', 'daily-income-chart', 'monthly-income-chart',
        'new-movement', 'daily-cut', 'recent-movements', 'expenses-by-category', 'spending-opportunities', 'gasoline',
    ], $ids);
})->with('finance summary modes');

it('links each indicator to its own detail and keeps the selected month', function (string $key, bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $url = route('finance.dashboard', ['month' => '2026-11', 'detail' => $key]);
    $xpath = financeSummaryDom($this->actingAs(User::factory()->create())->get($url));
    $grid = '//*[@id="financeDashboardGrid"]';

    expect($xpath->query($grid."/*[@data-dashboard-widget='$key']//a[@href='$url#indicator-detail']")->length)->toBe(1)
        ->and($xpath->query('//*[@id="indicator-detail"]')->length)->toBe(1)
        ->and($xpath->evaluate('string('.$grid.'/*[@data-dashboard-widget="indicator-detail" and @id="indicator-detail"])'))
        ->toContain(financeSummaryIndicators()[$key]);
})->with(array_keys(financeSummaryIndicators()))->with('finance summary modes');

it('omits unavailable credit and unrequested or unknown indicator details', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $this->actingAs(User::factory()->create());

    foreach ([[], ['detail' => 'credit-available'], ['detail' => 'unknown']] as $query) {
        $xpath = financeSummaryDom($this->get(route('finance.dashboard', $query)));
        expect($xpath->query('//*[@data-dashboard-widget="credit-available"]')->length)->toBe(0)
            ->and($xpath->query('//*[@id="indicator-detail" or @data-dashboard-widget="indicator-detail"]')->length)->toBe(0);
    }
})->with('finance summary modes');

it('restricts the backup card, actions and download link to the owner', function (bool $owner, bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $user = User::factory()->create(['email' => $owner ? 'owner@example.test' : 'member@example.test']);
    $download = ['type' => 'database', 'name' => 'example.zip'];
    $url = route('finance.security.backups.download', ['type' => $download['type'], 'filename' => $download['name']]);
    $xpath = financeSummaryDom($this->actingAs($user)
        ->withSession(['success' => 'Prueba', 'backup_download' => $download])
        ->get(route('finance.dashboard')));
    $card = '//*[@id="financeDashboardGrid"]/*[@data-dashboard-widget="security-backups"]';
    expect($xpath->query($card)->length)->toBe((int) $owner);

    foreach (['database', 'full'] as $type) {
        $action = route('finance.security.backups.'.$type);
        expect($xpath->query("//form[@action='$action']")->length)->toBe((int) $owner)
            ->and($xpath->query($card."//form[@action='$action' and @method='POST']//input[@name='_token' and @value!='']")->length)
            ->toBe((int) $owner);
    }
    expect($xpath->query("//a[@href='$url']")->length > 0)->toBe($owner)
        ->and($xpath->query('//input[@name="include_env"]')->length)->toBe((int) $owner);
})->with(['owner' => [true], 'member' => [false]])->with('finance summary modes');

it('keeps the working movement and daily cut forms inside their own summary widgets', function (bool $enabled) {
    config()->set('finance.orbita_enabled', $enabled);
    $user = User::factory()->create();
    $xpath = financeSummaryDom($this->actingAs($user)->get(route('finance.dashboard')));
    $forms = [
        'new-movement' => ['finance.movements.store', 'data-movement-form', [
            'input[@name="happened_on" and @type="date"]', 'select[@name="movement_type"]',
            'input[@name="amount" and @type="number" and @step="0.01"]', 'select[@name="account_id"]',
            'input[@name="description"]', 'select[@name="category_id"]', 'select[@name="person_id"]',
        ]],
        'daily-cut' => ['finance.cuts.store', 'data-cut-form', ['input[@name="cut_date" and @type="date"]']],
    ];
    foreach ($forms as $id => [$route, $marker, $controls]) {
        $action = route($route);
        $form = "//*[@id='financeDashboardGrid']/*[@data-dashboard-widget='$id']//form[@$marker and @method='POST' and @action='$action']";
        expect($xpath->query($form)->length)->toBe(1);
        foreach ([...$controls, 'input[@name="notes"]', 'input[@name="_token" and @value!=""]', 'button[@type="submit"]'] as $control) {
            expect($xpath->query($form.'//'.$control.'[not(@disabled)]')->length)->toBe(1);
        }
    }

    $accounts = Account::where('user_id', $user->id)->where('is_active', true)->pluck('id');
    $balances = [];
    $cut = '//*[@id="financeDashboardGrid"]/*[@data-dashboard-widget="daily-cut"]//form[@data-cut-form]';
    foreach ($xpath->query($cut.'//input[@data-cut-balance and @type="number" and not(@disabled)]') as $input) {
        $balances[] = $input->getAttribute('name');
    }
    expect($accounts)->not->toBeEmpty();
    $this->assertEqualsCanonicalizing($accounts->map(fn ($id) => "balances[$id]")->all(), $balances);
})->with('finance summary modes');
