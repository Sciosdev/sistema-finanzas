<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Finance\Account;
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
    public function __construct(private readonly CreditEffectiveScheduleService $schedule) {}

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
            'batch' => ['required', 'array:account,due_date,expected_balance_cents,charges'],
            'batch.account' => ['required', 'string', 'max:255'],
            'batch.due_date' => ['required', 'date_format:Y-m-d'],
            'batch.expected_balance_cents' => ['required', 'integer', 'min:0', 'max:99999999999999'],
            'batch.charges' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'batch.charges.*' => ['required', 'array:date,time,merchant,name,category,amount_cents,processing'],
            'batch.charges.*.date' => ['required', 'date_format:Y-m-d', 'before_or_equal:batch.due_date'],
            'batch.charges.*.time' => ['required', 'date_format:H:i'],
            'batch.charges.*.merchant' => ['required', 'string', 'max:255'],
            'batch.charges.*.name' => ['required', 'string', 'max:255'],
            'batch.charges.*.category' => ['required', 'string', 'max:255'],
            'batch.charges.*.amount_cents' => ['required', 'integer', 'min:1', 'max:99999999999999'],
            'batch.charges.*.processing' => ['present', 'boolean'],
        ])->validate();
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

    private function existingCharge(Collection $credits, array $charge): ?CreditPurchase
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
            if ($sameAmount && ($times[0] === [] || ($sameTime && !$sameMerchant))) {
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
        $projected = $before + array_sum(array_column($missing, 'amount_cents'));
        if ($projected !== $batch['expected_balance_cents']) {
            throw new DomainException("Saldo calculado de {$projected} centavos. Saldo esperado de {$batch['expected_balance_cents']} centavos.");
        }
        if ($mode === 'verify' && $missing !== []) {
            throw new DomainException('Faltan '.count($missing).' cargos en la cuenta.');
        }
        $after = $before;
        if ($mode === 'apply' && $missing !== []) {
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
            $after = $this->cycleCents($this->lockedCredits($owner, $account), $month);
            if ($after !== $projected) {
                throw new DomainException('El saldo guardado difiere del conciliado. Se revirtió el lote.');
            }
        }

        return ['mode' => $mode, 'before_cents' => $before, 'projected_cents' => $projected,
            'after_cents' => $after, 'expected_balance_cents' => $batch['expected_balance_cents'], 'charges' => $rows];
    }
}
