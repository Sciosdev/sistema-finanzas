<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Finance\Account;
use App\Models\Finance\CardRefund;
use App\Models\Finance\Category;
use App\Models\Finance\CreditPurchase;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreditStatementImportService
{
    public function __construct(
        private readonly CreditEffectiveScheduleService $schedule,
        private readonly CardRefundService $cardRefunds,
    ) {}

    public function run(array $batch, string $mode): array
    {
        if (!in_array($mode, ['preview', 'apply', 'verify'], true)) {
            throw new DomainException('Modo de importación desconocido.');
        }
        $this->validateBatch($batch);

        return DB::transaction(fn () => $this->registerStatement($batch, $mode), 3);
    }

    private function validateBatch(array $batch): void
    {
        Validator::make(['batch' => $batch], [
            'batch' => ['required', 'array:account,due_date,expected_balance_cents,charges,refunds'],
            'batch.account' => ['required', 'string', 'max:255'],
            'batch.due_date' => ['required', 'date_format:Y-m-d'],
            'batch.expected_balance_cents' => ['required', 'integer', 'min:0', 'max:99999999999999'],
            'batch.charges' => ['present', 'array', 'list', 'max:200'],
            'batch.charges.*' => ['required', 'array:date,time,merchant,name,category,amount_cents,processing'],
            'batch.charges.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:batch.due_date'],
            'batch.charges.*.time' => ['required', 'date_format:H:i'],
            'batch.charges.*.merchant' => ['required', 'string', 'max:255'],
            'batch.charges.*.name' => ['required', 'string', 'max:255'],
            'batch.charges.*.category' => ['required', 'string', 'max:255'],
            'batch.charges.*.amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999999'],
            'batch.charges.*.processing' => ['present', 'boolean'],
            'batch.refunds' => ['sometimes', 'array', 'list', 'max:200'],
            'batch.refunds.*' => ['required', 'array:reference,date,amount_cents,description,notes,purchase'],
            'batch.refunds.*.reference' => ['required', 'string', 'max:200', 'distinct:strict'],
            'batch.refunds.*.date' => ['required', 'date_format:Y-m-d'],
            'batch.refunds.*.amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999999'],
            'batch.refunds.*.description' => ['required', 'string', 'max:255'],
            'batch.refunds.*.notes' => ['required', 'string', 'max:5000'],
            'batch.refunds.*.purchase' => ['sometimes', 'array:date,time,merchant,amount_cents', 'required_array_keys:date,time,merchant,amount_cents'],
            'batch.refunds.*.purchase.date' => ['date_format:Y-m-d'],
            'batch.refunds.*.purchase.time' => ['date_format:H:i'],
            'batch.refunds.*.purchase.merchant' => ['string', 'max:255'],
            'batch.refunds.*.purchase.amount_cents' => ['integer', 'min:1', 'max:99999999999999'],
        ])->validate();
        $refunds = $batch['refunds'] ?? [];
        $count = count($batch['charges']) + count($refunds);
        if ($count < 1 || $count > 200) {
            throw new DomainException('El lote requiere entre 1 y 200 operaciones.');
        }
        foreach ($refunds as $refund) {
            $purchase = $refund['purchase'] ?? null;
            if (!is_int($refund['amount_cents']) || trim($refund['reference']) !== $refund['reference']
                || ($purchase !== null && (!is_int($purchase['amount_cents'])
                    || $purchase['date'] > $refund['date'] || $this->normalizedMerchant($purchase['merchant']) === ''))) {
                throw new DomainException('Revisa la referencia, el importe y la compra de origen de la devolución.');
            }
        }
        if (!is_int($batch['expected_balance_cents'])) {
            throw new DomainException('expected_balance_cents debe ser un entero JSON.');
        }
        $seen = [];
        foreach ($batch['charges'] as $charge) {
            if (!is_int($charge['amount_cents']) || !is_bool($charge['processing'])) {
                throw new DomainException('Cada cargo requiere centavos enteros y processing true o false.');
            }
            $merchant = $this->normalizedMerchant($charge['merchant']);
            if ($merchant === '') {
                throw new DomainException('El comercio debe identificar la compra.');
            }
            $key = implode('|', [$charge['date'], $charge['time'], $merchant]);
            if (isset($seen[$key])) {
                throw new DomainException('El lote contiene cargos indistinguibles por comercio, fecha y hora.');
            }
            $seen[$key] = true;
        }
    }

    private function normalizedMerchant(string $value): string
    {
        return (string) Str::of($value)->lower()->ascii()->replaceMatches('/[^a-z0-9]+/', ' ')->trim();
    }

    private function decimalAmount(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    private function existingCharge(Collection $credits, array $charge, bool $allowUntimedMatch = false): ?CreditPurchase
    {
        $found = null;
        $merchant = $this->normalizedMerchant($charge['merchant']);
        foreach ($credits as $credit) {
            $details = $credit->name.' '.$credit->notes;
            preg_match_all('/(?<!\d)(?:[01]\d|2[0-3]):[0-5]\d(?!\d)/', $details, $times);
            $sameTime = in_array($charge['time'], $times[0], true);
            $sameAmount = $credit->total_amount === $this->decimalAmount($charge['amount_cents']);
            // Ambas convenciones de captura guardan el comercio literal antes de «Operación del».
            if (preg_match('/^(?:Nu:\s*)?(.+?)[.,]\s*operaci[oó]n del\s+/iu', (string) $credit->notes, $match)
                && $this->normalizedMerchant($match[1]) !== $merchant) {
                continue;
            }
            $sameMerchant = $this->normalizedMerchant($credit->name) === $this->normalizedMerchant($charge['name'])
                || str_contains(' '.$this->normalizedMerchant($details).' ', ' '.$merchant.' ');
            if ($allowUntimedMatch && $times[0] === []) {
                $sameTime = $sameAmount && $sameMerchant;
            }
            if ($sameAmount && ((!$allowUntimedMatch && $times[0] === []) || ($sameTime && !$sameMerchant))) {
                throw new DomainException("Coincidencia ambigua con el crédito #{$credit->id}. Revisa el comercio y la hora.");
            }
            if ($sameTime && $sameMerchant) {
                if (!$sameAmount || $found !== null) {
                    throw new DomainException("Importe o duplicado incompatible en el crédito #{$credit->id}.");
                }
                $found = $credit;
            }
        }

        return $found;
    }

    private function lockedCredits(User $owner, Account $account): Collection
    {
        $lock = fn ($query) => $query->orderBy('id')->lockForUpdate();

        return CreditPurchase::where('user_id', $owner->id)->where('account_id', $account->id)
            ->with(['installments' => $lock, 'freePayments' => $lock])->orderBy('id')->lockForUpdate()->get();
    }

    private function cycleCents(Collection $credits, Carbon $month): int
    {
        $this->schedule->flush();

        return $credits->sum(fn (CreditPurchase $credit) => (int) round($this->schedule->effectiveTotalForMonth($credit, $month) * 100));
    }

    private function prepareRefunds(array $refunds, User $owner, Account $account, Carbon $month, Collection $byDate): array
    {
        $rows = [];
        $missing = [];
        $remaining = [];
        foreach ($refunds as $i => $input) {
            $original = null;
            if (isset($input['purchase'])) {
                $purchase = $input['purchase'];
                // Un comercio puede tener una compra y una retención a la misma hora.
                $candidates = $byDate->get($purchase['date'], collect())
                    ->whereStrict('total_amount', $this->decimalAmount($purchase['amount_cents']));
                $original = $this->existingCharge($candidates, $purchase + ['name' => $purchase['merchant']], true);
                if (!$original) {
                    throw new DomainException('No se encontró la compra de origen de la devolución en esta tarjeta.');
                }
            }
            $key = 'stmt:'.hash('sha256', $account->id.'|'.$input['reference']);
            $attributes = [
                'account_id' => $account->id, 'reference_credit_purchase_id' => $original?->id,
                'received_on' => $input['date'], 'period_month' => $month->toDateString(),
                'amount' => $this->decimalAmount($input['amount_cents']),
                'description' => trim($input['description']), 'notes' => trim($input['notes']),
            ];
            $existing = CardRefund::where('user_id', $owner->id)->where('idempotency_key', $key)->first();
            if ($existing) {
                if ((clone $existing)->fill($attributes)->isDirty()
                    || (int) round($existing->allocations()->sum('amount_applied') * 100) !== $input['amount_cents']) {
                    throw new DomainException('La referencia ya existe con otros datos o aplicaciones.');
                }
            } else {
                $manualMatch = CardRefund::where('user_id', $owner->id)->where('account_id', $account->id)
                    ->whereDate('period_month', $month)->whereDate('received_on', $input['date'])
                    ->where('amount', $attributes['amount'])->where('idempotency_key', 'not like', 'stmt:%')
                    ->where(fn ($query) => $query->where('description', $attributes['description'])->orWhere('notes', $attributes['notes']))
                    ->exists();
                if ($manualMatch) {
                    throw new DomainException('Hay una devolución manual coincidente. Revisa su folio antes de continuar.');
                }
                if ($original) {
                    if (!isset($remaining[$original->id])) {
                        $refunded = CardRefund::where('user_id', $owner->id)->where('account_id', $account->id)
                            ->where('reference_credit_purchase_id', $original->id)->sum('amount');
                        $remaining[$original->id] = $input['purchase']['amount_cents'] - (int) round($refunded * 100);
                    }
                    $remaining[$original->id] -= $input['amount_cents'];
                    if ($remaining[$original->id] < 0) {
                        throw new DomainException('Las devoluciones superan el importe de la compra de origen.');
                    }
                }
                $missing[$i] = ['key' => $key, 'original' => $original, 'input' => $input];
            }
            $rows[$i] = ['reference' => $input['reference'], 'date' => $input['date'], 'amount_cents' => $input['amount_cents'],
                'original_credit_id' => $original?->id, 'id' => $existing?->id, 'result' => $existing ? 'existing' : 'missing'];
        }

        return [$rows, $missing];
    }

    private function registerStatement(array $batch, string $mode): array
    {
        $owner = User::where('email', config('finance.owner_email'))->lockForUpdate()->sole();
        $account = Account::where('user_id', $owner->id)->where('is_active', true)
            ->where('name', $batch['account'])->lockForUpdate()->sole();
        $due = $batch['due_date'];
        $month = Carbon::parse($due)->startOfMonth();
        $credits = $this->lockedCredits($owner, $account);
        $byDate = $credits->groupBy(fn ($credit) => $credit->purchase_date->toDateString());
        $before = $this->cycleCents($credits, $month);
        $missing = [];
        $rows = [];
        $used = [];
        foreach ($batch['charges'] as $index => $charge) {
            $category = Category::where('user_id', $owner->id)->where('type', 'expense')->where('is_active', true)
                ->where('name', $charge['category'])->sole();
            $found = $this->existingCharge($byDate->get($charge['date'], collect()), $charge);
            if ($found) {
                $installment = $found->installments->sole();
                if (isset($used[$found->id]) || $installment->due_date?->toDateString() !== $due
                    || $installment->period_month?->toDateString() !== $month->toDateString()
                    || $installment->amount !== $this->decimalAmount($charge['amount_cents']) || $found->category_id != $category->id) {
                    throw new DomainException("El crédito #{$found->id} requiere revisión antes de conciliar el lote.");
                }
                $used[$found->id] = true;
            } else {
                $missing[$index] = $charge + ['category_id' => $category->id];
            }
            $rows[$index] = ['name' => $charge['name'], 'date' => $charge['date'], 'time' => $charge['time'],
                'amount_cents' => $charge['amount_cents'], 'id' => $found?->id,
                'result' => $found ? 'existing' : 'missing'];
        }
        [$refundRows, $missingRefunds] = $this->prepareRefunds($batch['refunds'] ?? [], $owner, $account, $month, $byDate);
        $projected = $before + array_sum(array_column($missing, 'amount_cents'))
            - array_sum(array_map(fn ($refund) => $refund['input']['amount_cents'], $missingRefunds));
        if ($projected !== $batch['expected_balance_cents']) {
            throw new DomainException("Saldo calculado de {$projected} centavos. Saldo esperado de {$batch['expected_balance_cents']} centavos.");
        }
        if ($mode === 'verify' && ($missing !== [] || $missingRefunds !== [])) {
            throw new DomainException('Aún faltan operaciones del lote en la cuenta.');
        }
        $after = $before;
        if ($mode === 'apply' && ($missing !== [] || $missingRefunds !== [])) {
            foreach ($missing as $index => $charge) {
                $amount = $this->decimalAmount($charge['amount_cents']);
                $notes = "{$charge['merchant']}. Operación del {$charge['date']} a las {$charge['time']}.";
                if ($charge['processing']) {
                    $notes .= ' Por procesar en la captura.';
                }
                $credit = CreditPurchase::create([
                    'user_id' => $owner->id, 'account_id' => $account->id, 'category_id' => $charge['category_id'],
                    'purchase_date' => $charge['date'], 'name' => $charge['name'], 'total_amount' => $amount,
                    'months' => 1, 'first_due_month' => $month->toDateString(), 'is_manual_schedule' => true,
                    'notes' => $notes,
                ]);
                $credit->installments()->create([
                    'user_id' => $owner->id, 'period_month' => $month->toDateString(), 'due_date' => $due,
                    'installment_number' => 1, 'amount' => $amount, 'paid_amount' => 0, 'status' => 'pending', 'notes' => $notes,
                ]);
                $rows[$index]['id'] = $credit->id;
                $rows[$index]['result'] = 'created';
            }
            foreach ($missingRefunds as $index => $item) {
                $refund = $item['input'];
                $recorded = $this->cardRefunds->create(
                    $owner, $account, Carbon::parse($refund['date']), $month, $refund['amount_cents'] / 100,
                    $refund['description'], $refund['notes'], $item['key'], $item['original'],
                );
                $refundRows[$index]['id'] = $recorded->id;
                $refundRows[$index]['result'] = 'created';
            }
            $after = $this->cycleCents($this->lockedCredits($owner, $account), $month);
            if ($after !== $projected) {
                throw new DomainException('El saldo guardado difiere del conciliado. Se revirtió el lote.');
            }
        }

        return ['mode' => $mode, 'before_cents' => $before, 'projected_cents' => $projected,
            'after_cents' => $after, 'expected_balance_cents' => $batch['expected_balance_cents'], 'charges' => $rows]
            + (array_key_exists('refunds', $batch) ? ['refunds' => $refundRows] : []);
    }
}
