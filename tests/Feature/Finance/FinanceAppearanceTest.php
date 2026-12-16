<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config()->set('finance.orbita_enabled', true);
});

function assertFinanceAppearance(TestResponse $response, int $pickerCount): DOMXPath
{
    $response->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    $assets = [
        'link[@rel="stylesheet" and contains(@href, "css/finance-appearance.css")]',
        'script[contains(@src, "js/finance-appearance.js")]',
    ];
    $copies = $pickerCount > 0 ? 1 : 0;
    foreach ($assets as $asset) {
        expect($xpath->query("//$asset")->length)->toBe($copies)
            ->and($xpath->query("//head/$asset")->length)->toBe($copies);
    }

    $pickers = $xpath->query('//*[@data-finance-appearance-picker]');
    expect($pickers->length)->toBe($pickerCount)
        ->and($xpath->query('//*[@data-appearance-choice]')->length)->toBe(2 * $pickerCount);

    foreach ($pickers as $picker) {
        foreach (['classic' => 'Clásico', 'orbita' => 'Órbita'] as $choice => $label) {
            $buttons = $xpath->query(".//button[@type='button' and @data-appearance-choice='$choice']", $picker);
            expect($buttons->length)->toBe(1)
                ->and($buttons->item(0)->getAttribute('aria-pressed'))->toBe($choice === 'classic' ? 'true' : 'false')
                ->and($buttons->item(0)->textContent)->toContain($label);
        }
    }

    return $xpath;
}

it('offers one appearance picker on the guest login screen', function () {
    assertFinanceAppearance($this->get(route('login')), 1);
});

it('keeps the selected month, indicator detail and saved layout on every dashboard route', function (string $routeName) {
    $layout = [
        'order' => ['expenses-real', 'income-real'],
        'sizes' => ['income-real' => 2],
        'hidden' => ['san-juan-profit'],
        'autoLayout' => false,
    ];
    $user = User::factory()->create(['dashboard_layout' => $layout]);
    $response = $this->actingAs($user)->get(route($routeName, ['month' => '2026-11', 'detail' => 'income-real']));

    $xpath = assertFinanceAppearance($response, 2);
    expect($xpath->query('//input[@type="month" and @name="month" and @value="2026-11"]')->length)->toBe(1)
        ->and($xpath->evaluate('string(//*[@id="indicator-detail"])'))->toContain('Ingresos reales')
        ->and(json_decode($xpath->evaluate('string(//*[@id="financeDashboardGrid"]/@data-server-layout)'), true))->toBe($layout)
        ->and($user->refresh()->dashboard_layout)->toBe($layout);
})->with(['root', 'dashboard.index', 'finance.dashboard']);

it('keeps appearance in the mobile menu and desktop header, outside quick capture', function () {
    $response = $this->actingAs(User::factory()->create())
        ->get(route('finance.movements.index', ['capture' => 1]));

    $xpath = assertFinanceAppearance($response, 2);
    expect($xpath->query('//*[@id="nuevo-movimiento"]//form[@data-movement-form]')->length)->toBe(1)
        ->and($xpath->query('//*[@id="finance-sidebar"]/*[contains(@class,"d-md-none")]/*[@data-finance-appearance-picker]')->length)->toBe(1)
        ->and($xpath->query('//header//*[@data-finance-appearance-picker]')->length)->toBe(1)
        ->and($xpath->query('//*[contains(@class,"page-content")]//*[@data-finance-appearance-picker]')->length)->toBe(0);
});

it('omits appearance controls and assets when disabled', function (string $routeName) {
    config()->set('finance.orbita_enabled', false);
    if ($routeName !== 'login') {
        $this->actingAs(User::factory()->create());
    }

    assertFinanceAppearance($this->get(route($routeName)), 0);
})->with(['login', 'finance.dashboard', 'finance.movements.index']);
