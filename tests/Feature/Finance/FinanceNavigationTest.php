<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    config()->set('finance.orbita_enabled', true);
    config()->set('finance.owner_email', 'owner@example.test');
});

function financeNavigationDom(TestResponse $response): DOMXPath
{
    $response->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

    return new DOMXPath($document);
}

function assertFinanceSessionForm(DOMXPath $xpath, DOMElement $form): void
{
    expect(strtoupper($form->getAttribute('method')))->toBe('POST')
        ->and($xpath->query('.//input[@name="_token" and @type="hidden" and @value!="" and not(@disabled)]', $form)->length)->toBe(1)
        ->and($xpath->query('.//button[@type="submit" and not(@disabled)]', $form)->length)->toBe(1);
}

it('shows exactly the sidebar destinations allowed for the signed-in user', function (bool $owner) {
    $user = User::factory()->create(['email' => $owner ? 'owner@example.test' : 'user@example.test']);
    $xpath = financeNavigationDom($this->actingAs($user)->get(route('finance.movements.index')));

    $routes = [
        'dashboard', 'movements.index', 'reports.index', 'imports.historical.index',
        'monthly-review.index', 'pending.index', 'cuts.index', 'projection.index',
        'planned.index', 'expected-incomes.index', 'reminders.index', 'credits.index',
        'san-juan.index', 'categories.index', 'accounts.index', 'operations.index',
    ];
    if ($owner) {
        array_push($routes, 'users.index', 'security.index', 'health.index');
    }

    $destinations = [];
    foreach ($xpath->query('//*[@id="navbar-nav"]//a[@href]') as $link) {
        $destinations[] = $link->getAttribute('href');
    }

    $this->assertEqualsCanonicalizing(
        array_map(fn (string $name) => route('finance.'.$name), $routes),
        $destinations,
    );
})->with(['owner' => [true], 'member' => [false]]);

it('marks only Resumen as current in both navigation bars on every dashboard entry', function (string $routeName) {
    $response = $this->actingAs(User::factory()->create())
        ->get(route($routeName, ['month' => '2026-11', 'detail' => 'income-real']));
    $xpath = financeNavigationDom($response);

    foreach (['//*[@id="navbar-nav"]', '//*[contains(concat(" ", normalize-space(@class), " "), " finance-bottom-nav ")]'] as $nav) {
        $current = $xpath->query($nav.'//a[@aria-current="page"]');
        expect($current->length)->toBe(1)
            ->and($current->item(0)->getAttribute('href'))->toBe(route('finance.dashboard'))
            ->and($current->item(0)->textContent)->toContain('Resumen');
    }
})->with(['root', 'dashboard.index', 'finance.dashboard']);

it('distinguishes the mobile capture shortcut from movement history', function (bool $capture) {
    $response = $this->actingAs(User::factory()->create())
        ->get(route('finance.movements.index', $capture ? ['capture' => 1] : []));
    $xpath = financeNavigationDom($response);
    $nav = '//nav[contains(@class, "finance-bottom-nav")]';
    $current = $xpath->query($nav.'/*[@aria-current]');
    expect($xpath->query($nav.'/*')->length)->toBe(5)
        ->and($current->length)->toBe(1)
        ->and($current->item(0)->textContent)->toContain($capture ? 'Capturar' : 'Movim.')
        ->and($current->item(0)->getAttribute('aria-current'))->toBe($capture ? 'location' : 'page')
        ->and($xpath->query($nav.'/a[3]')->item(0)->getAttribute('href'))
        ->toBe(route('finance.movements.index', ['capture' => 1]).'#nuevo-movimiento');
})->with([false, true]);

it('keeps logout as a CSRF-protected POST in both account menus', function () {
    $xpath = financeNavigationDom($this->actingAs(User::factory()->create())->get(route('finance.dashboard')));
    $logout = route('logout');

    expect($xpath->query("//a[@href='$logout']")->length)->toBe(0);
    foreach (['//*[@id="navbar-nav"]', '//header'] as $menu) {
        $forms = $xpath->query($menu."//form[@action='$logout']");
        expect($forms->length)->toBe(1);
        assertFinanceSessionForm($xpath, $forms->item(0));
    }
});

it('takes guests to the real login form with the session fields intact', function () {
    $login = route('login');
    $this->get(route('finance.dashboard'))->assertRedirect($login);
    $xpath = financeNavigationDom($this->get($login));
    $forms = $xpath->query("//form[@action='$login']");
    expect($forms->length)->toBe(1);
    $form = $forms->item(0);
    assertFinanceSessionForm($xpath, $form);

    foreach (['email' => 'email', 'password' => 'password', 'remember' => 'checkbox'] as $name => $type) {
        expect($xpath->query(".//input[@name='$name' and @type='$type' and not(@disabled)]", $form)->length)->toBe(1);
    }
});
