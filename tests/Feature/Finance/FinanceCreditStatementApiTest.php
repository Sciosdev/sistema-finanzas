<?php

use App\Services\Finance\CreditStatementImportService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->token = bin2hex(random_bytes(32));
    $this->batch = ['account' => 'Tarjeta de prueba', 'expected_balance_cents' => 123];
    $this->body = json_encode($this->batch, JSON_THROW_ON_ERROR);
    $this->approval = [
        'token_sha256' => hash('sha256', $this->token),
        'body_sha256' => hash('sha256', $this->body),
        'expires_at' => now()->addMinutes(10)->timestamp,
        'allow_apply' => true,
    ];
    $this->sendBatch = fn (string $mode, string $body, string $token) => $this->call(
        'POST', 'https://localhost/api/finance/credit-statements/'.$mode, [], [], [],
        ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token], $body
    );
});

it('executes the approved body in the requested mode', function (string $mode) {
    Storage::disk('local')->put('finance-credit-statement-approval.json', json_encode($this->approval));
    $this->mock(CreditStatementImportService::class)->shouldReceive('run')
        ->once()->with($this->batch, $mode)->andReturn(['mode' => $mode]);

    $response = ($this->sendBatch)($mode, $this->body, $this->token);
    $response->assertOk()->assertExactJson(['ok' => true, 'result' => ['mode' => $mode]]);
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
})->with(['preview', 'apply', 'verify']);

it('allows the read-only proof to check the batch and rejects trying to apply it', function () {
    $approval = array_replace($this->approval, ['allow_apply' => false]);
    Storage::disk('local')->put('finance-credit-statement-approval.json', json_encode($approval));
    $service = $this->mock(CreditStatementImportService::class);
    foreach (['preview', 'verify'] as $mode) {
        $service->shouldReceive('run')->once()->with($this->batch, $mode)->andReturn(['mode' => $mode]);
        ($this->sendBatch)($mode, $this->body, $this->token)->assertOk()->assertJsonPath('result.mode', $mode);
    }
    $service->shouldNotReceive('run')->with($this->batch, 'apply');
    ($this->sendBatch)('apply', $this->body, $this->token)->assertUnauthorized();
});

it('requires explicit boolean scope even for a read-only proof', function (string $mode, string $scope) {
    $approval = $this->approval;
    if ($scope === 'absent') {
        unset($approval['allow_apply']);
    } else {
        $approval['allow_apply'] = 'true';
    }
    Storage::disk('local')->put('finance-credit-statement-approval.json', json_encode($approval));
    $this->mock(CreditStatementImportService::class)->shouldNotReceive('run');
    ($this->sendBatch)($mode, $this->body, $this->token)->assertUnauthorized();
})->with(['preview', 'apply', 'verify'])->with(['absent', 'string']);

it('rejects an absent or invalid approval before calling the importer', function (string $case) {
    $approval = $this->approval;
    $body = $this->body;
    $token = $this->token;
    match ($case) {
        'wrong_token' => $token = bin2hex(random_bytes(32)),
        'short_token' => [$token, $approval['token_sha256']] = ['short', hash('sha256', 'short')],
        'changed_body' => $body .= ' ',
        'expired' => $approval['expires_at'] = now()->subSecond()->timestamp,
        'excessive_lifetime' => $approval['expires_at'] = now()->addMinutes(16)->timestamp,
        'missing_hash' => $approval['body_sha256'] = null,
        default => null,
    };
    if ($case !== 'absent') {
        Storage::disk('local')->put('finance-credit-statement-approval.json',
            $case === 'malformed' ? '{' : json_encode($approval));
    }
    $this->mock(CreditStatementImportService::class)->shouldNotReceive('run');
    $response = ($this->sendBatch)('apply', $body, $token);
    $response->assertUnauthorized()->assertExactJson(['ok' => false, 'status' => 'unauthorized']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
})->with(['absent', 'malformed', 'wrong_token', 'short_token', 'changed_body', 'expired', 'excessive_lifetime', 'missing_hash']);

it('restricts the available modes, transport and size', function () {
    $this->mock(CreditStatementImportService::class)->shouldNotReceive('run');
    ($this->sendBatch)('other', $this->body, $this->token)->assertNotFound();
    ($this->sendBatch)('apply', str_repeat(' ', 262145), $this->token)->assertStatus(413);
    $this->postJson('http://localhost/api/finance/credit-statements/apply', [])->assertForbidden();
});

it('returns a generic reconciliation error when the approved import conflicts', function () {
    Storage::disk('local')->put('finance-credit-statement-approval.json', json_encode($this->approval));
    $this->mock(CreditStatementImportService::class)->shouldReceive('run')
        ->once()->andThrow(new DomainException('Private details'));
    ($this->sendBatch)('apply', $this->body, $this->token)->assertConflict()
        ->assertExactJson(['ok' => false, 'status' => 'reconciliation_conflict']);
});
