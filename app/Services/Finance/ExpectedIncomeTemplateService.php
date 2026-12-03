<?php

namespace App\Services\Finance;

use App\Models\Finance\ExpectedIncome;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpectedIncomeTemplateService
{
    public const KEY_PREFIX = 'income-template:';

    public function review(User $user, Carbon $sourceMonth, Carbon $targetMonth): Collection
    {
        return $this->prepare($user, $sourceMonth, $targetMonth);
    }

    public function moveIncome(User $user, ExpectedIncome $income, array $attributes): void
    {
        DB::transaction(function () use ($user, $income, $attributes) {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $originId = $this->originId($income);
            $month = Carbon::parse($attributes['period_month']);
            $newKey = self::KEY_PREFIX.$originId.':'.$month->format('Y-m');
            $alreadyExists = ExpectedIncome::where('user_id', $user->id)
                ->whereDate('period_month', $month->toDateString())
                ->where('id', '!=', $income->id)
                ->where(fn ($query) => $query->whereKey($originId)->orWhere('import_key', $newKey))
                ->exists();
            if ($alreadyExists) {
                throw ValidationException::withMessages(['period_month' => 'Este ingreso ya existe en el mes elegido.']);
            }

            if (str_starts_with((string) $income->import_key, self::KEY_PREFIX)) {
                $attributes['import_key'] = $newKey;
            }
            $income->update($attributes);
        });
    }

    public function copy(User $user, Carbon $sourceMonth, Carbon $targetMonth, ?array $selected, array $drafts): array
    {
        return DB::transaction(function () use ($user, $sourceMonth, $targetMonth, $selected, $drafts) {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $incomes = $this->prepare($user, $sourceMonth, $targetMonth, $drafts, true);

            if ($selected !== null) {
                $incomes = $incomes->whereIn('id', $selected);
                if ($incomes->count() !== count($selected)) {
                    throw ValidationException::withMessages([
                        'selected' => 'Algún ingreso seleccionado ya no está disponible en el mes de origen. Revisa la plantilla de nuevo.',
                    ]);
                }
            }

            $copied = 0;
            foreach ($incomes as $income) {
                if ($income->already_in_target) {
                    continue;
                }

                ExpectedIncome::create([
                    ...$income->only(['user_id', 'name', 'account_id', 'category_id', 'person_id', 'is_rent', 'exclude_from_forecast', 'notes']),
                    'period_month' => $targetMonth->toDateString(),
                    'due_date' => $income->template_due_date,
                    'amount' => $drafts[$income->id]['amount'] ?? $income->amount,
                    'received_amount' => 0,
                    'status' => 'pending',
                    'import_key' => $income->template_key,
                ]);
                $copied++;
            }

            return [$copied, $incomes->count() - $copied];
        });
    }

    private function prepare(User $user, Carbon $sourceMonth, Carbon $targetMonth, array $drafts = [], bool $lock = false): Collection
    {
        $manual = ExpectedIncome::where('user_id', $user->id)
            ->where(fn ($query) => $query->whereNull('import_key')->orWhere('import_key', 'not like', 'rental-contract:%'))
            ->when($lock, fn ($query) => $query->lockForUpdate());
        $sources = (clone $manual)->whereDate('period_month', $sourceMonth->toDateString())
            ->when(! $lock, fn ($query) => $query->with(['person', 'account', 'category']))
            ->orderByRaw('due_date is null, due_date asc')->orderBy('name')->orderBy('id')->get();
        $targets = (clone $manual)->whereDate('period_month', $targetMonth->toDateString())->orderBy('id')->get();

        // Una copia conserva su origen aun si cambian el día o el importe de la quincena.
        $byOrigin = $targets->keyBy(fn ($target) => $this->originId($target));
        $remaining = $targets->keyBy('id');
        foreach ($sources as $income) {
            $originId = $this->originId($income);
            $income->template_key = self::KEY_PREFIX.$originId.':'.$targetMonth->format('Y-m');
            $draft = $drafts[$income->id] ?? [];
            $date = $income->due_date
                ? $targetMonth->copy()->day(min($income->due_date->day, $targetMonth->daysInMonth))->toDateString()
                : null;
            $income->original_template_due_date = $date;
            $income->template_due_date = array_key_exists('due_date', $draft) ? $draft['due_date'] : $date;
            $matched = $byOrigin->get($originId);
            $income->already_in_target = $matched !== null;
            if ($matched) {
                $remaining->forget($matched->id);
            }
        }

        // Las altas manuales y las copias antiguas carecen de origen. Cada fila puede
        // cubrir una sola quincena. Para fechas iguales se empareja primero por importe.
        $byOccurrence = $remaining->groupBy(fn ($target) => $this->occurrenceKey($target, $target->due_date?->toDateString()), preserveKeys: true);
        $this->matchOccurrences($sources, $byOccurrence, 'original_template_due_date');
        if ($drafts !== []) {
            $this->matchOccurrences($sources, $byOccurrence, 'template_due_date', $drafts);
        }

        return $sources;
    }

    private function matchOccurrences(Collection $sources, Collection $byOccurrence, string $dateField, array $drafts = []): void
    {
        foreach ([true, false] as $requireSameAmount) {
            foreach ($sources->where('already_in_target', false) as $income) {
                $candidates = $byOccurrence->get($this->occurrenceKey($income, $income->{$dateField}));
                if (! $candidates) {
                    continue;
                }
                $amount = $drafts[$income->id]['amount'] ?? $income->amount;
                $match = $requireSameAmount
                    ? $candidates->first(fn ($candidate) => (float) $candidate->amount === (float) $amount)
                    : $candidates->first();
                if ($match) {
                    $income->already_in_target = true;
                    $candidates->forget($match->id);
                }
            }
        }
    }

    private function originId(ExpectedIncome $income): int
    {
        if (preg_match('/^income-template:(\d+):\d{4}-\d{2}$/', (string) $income->import_key, $matches)) {
            return (int) $matches[1];
        }

        return $income->id;
    }

    private function occurrenceKey(ExpectedIncome $income, ?string $dueDate): string
    {
        return json_encode([$income->person_id, Str::lower(trim($income->name)), $dueDate], JSON_THROW_ON_ERROR);
    }
}
