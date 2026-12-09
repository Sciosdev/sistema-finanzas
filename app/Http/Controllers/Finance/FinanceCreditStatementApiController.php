<?php

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Services\Finance\CardRefundConflict;
use App\Services\Finance\CreditStatementImportService;
use DomainException;
use Illuminate\Database\MultipleRecordsFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use JsonException;
use Throwable;

class FinanceCreditStatementApiController extends Controller
{
    private const APPROVAL_FILE = 'finance-credit-statement-approval.json';
    private const MAX_BODY_BYTES = 262144;
    private const MAX_APPROVAL_SECONDS = 900;

    public function __invoke(Request $request, string $mode, CreditStatementImportService $imports): JsonResponse
    {
        if (! $request->isSecure()) {
            return $this->error('https_required', 403);
        }
        if ($request->getContentTypeFormat() !== 'json') {
            return $this->error('json_required', 415);
        }
        if ((int) $request->headers->get('Content-Length') > self::MAX_BODY_BYTES) {
            return $this->error('body_too_large', 413);
        }

        try {
            $body = stream_get_contents($request->getContent(true), self::MAX_BODY_BYTES + 1);
            if ($body === false || strlen($body) > self::MAX_BODY_BYTES) {
                return $this->error('body_too_large', 413);
            }
            if (! $this->authorized($request, $body, $mode)) {
                return $this->error('unauthorized', 401);
            }

            $batch = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($batch) || array_is_list($batch)) {
                return $this->error('invalid_batch', 422);
            }
            $result = $imports->run($batch, $mode);

            return $this->response(['ok' => true, 'result' => $result], 200);
        } catch (JsonException|ValidationException) {
            return $this->error('invalid_batch', 422);
        } catch (DomainException|CardRefundConflict|RecordsNotFoundException|MultipleRecordsFoundException) {
            return $this->error('reconciliation_conflict', 409);
        } catch (Throwable $error) {
            Log::error('Credit statement import failed.', ['type' => $error::class]);

            return $this->error('import_failed', 500);
        }
    }

    private function authorized(Request $request, string $body, string $mode): bool
    {
        $token = $request->bearerToken();
        if (! is_string($token) || strlen($token) < 32 || strlen($token) > 256) {
            return false;
        }

        $contents = Storage::disk('local')->get(self::APPROVAL_FILE);
        $approval = is_string($contents) ? json_decode($contents, true, 8) : null;
        $expires = $approval['expires_at'] ?? null;
        $tokenHash = $approval['token_sha256'] ?? null;
        $bodyHash = $approval['body_sha256'] ?? null;
        $allowApply = $approval['allow_apply'] ?? null;
        $now = now()->getTimestamp();

        return is_int($expires) && $expires > $now && $expires <= $now + self::MAX_APPROVAL_SECONDS
            && is_bool($allowApply) && ($mode !== 'apply' || $allowApply)
            && is_string($tokenHash) && hash_equals($tokenHash, hash('sha256', $token))
            && is_string($bodyHash) && hash_equals($bodyHash, hash('sha256', $body));
    }

    private function error(string $code, int $status): JsonResponse
    {
        return $this->response(['ok' => false, 'status' => $code], $status);
    }

    private function response(array $data, int $status): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store']);
    }
}
