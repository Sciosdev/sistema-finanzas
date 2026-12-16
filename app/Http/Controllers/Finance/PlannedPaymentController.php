<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\PreparesFinanceData;
use App\Models\Finance\Account;
use App\Models\Finance\CreditInstallment;
use App\Models\Finance\CreditPurchase;
use App\Models\Finance\Movement;
use App\Models\Finance\PlannedPayment;
use App\Services\Finance\CreditEffectiveScheduleService;
use App\Services\Finance\CreditFreePaymentService;
use App\Services\Finance\CreditPlannedSeriesService;
use App\Services\Finance\FinanceCatalogService;
use App\Services\Finance\FinanceDeletionSnapshotService;
use App\Services\Finance\FinanceSummaryService;
use App\Support\FinanceMonth;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlannedPaymentController extends Controller
{
    use PreparesFinanceData;

    private const COPY_MONTH_RULES = [
        'source_month' => ['required', 'date_format:Y-m'],
        'target_month' => ['required', 'date_format:Y-m', 'different:source_month'],
    ];

    public function __construct(
        private readonly FinanceCatalogService $catalogs,
        private readonly FinanceSummaryService $summaryService,
        private readonly FinanceDeletionSnapshotService $deleteSnapshots,
        private readonly CreditEffectiveScheduleService $creditSchedule,
        private readonly CreditFreePaymentService $freePayments,
        private readonly CreditPlannedSeriesService $plannedSeries,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        [$start, $end] = $this->summaryService->monthRange($request->query('month', now()->format('Y-m')));

        $payments = PlannedPayment::with(['account', 'category', 'person', 'movement', 'creditPurchase.account', 'creditInstallment.creditPurchase'])
            ->where('user_id', $user->id)
            ->whereNull('credit_installment_id')
            ->whereBetween('period_month', [$start->toDateString(), $end->toDateString()])
            ->orderByRaw('due_date is null, due_date asc')
            ->orderBy('name')
            ->get();

        $creditInstallments = CreditInstallment::with(['movement', 'plannedPayment', 'creditPurchase.account', 'creditPurchase.category', 'creditPurchase.installments', 'creditPurchase.freePayments'])
            ->where('user_id', $user->id)
            ->whereBetween('period_month', [$start->toDateString(), $end->toDateString()])
            ->orderByRaw('due_date is null, due_date asc')
            ->orderBy('installment_number')
            ->get();

        $paymentTotals = $this->summaryService->obligationTotals(
            $this->summaryService->monthObligations($user, $start, $end)
        );
        $accounts = $this->accountsFor($user);
        $creditAccounts = $accounts
            ->filter(fn ($account) => in_array($account->type, ['card', 'credit'], true))
            ->values();

        if ($creditAccounts->isEmpty()) {
            $creditAccounts = $accounts;
        }

        $creditPurchases = CreditPurchase::with('account')
            ->where('user_id', $user->id)
            ->where('status', '!=', 'paid')
            ->orderByDesc('purchase_date')
            ->orderBy('name')
            ->get();

        $expenseMovements = Movement::with(['account', 'category', 'person'])
            ->where('user_id', $user->id)
            ->where('movement_type', 'expense')
            ->whereNotIn('id', $this->assignedExpenses($user->id))
            ->whereBetween('happened_on', [$start->toDateString(), $end->copy()->endOfDay()->toDateTimeString()])
            ->orderByDesc('happened_on')
            ->orderByDesc('id')
            ->get();

        return view('finance.planned.index', [
            'payments' => $payments,
            'creditInstallments' => $creditInstallments,
            'linkedInstallmentIds' => PlannedPayment::where('user_id', $user->id)
                ->whereNotNull('credit_installment_id')
                ->pluck('credit_installment_id')
                ->all(),
            'creditInstallmentSummaries' => $this->creditInstallmentSummaries($creditInstallments),
            // Pendiente efectivo por mensualidad (ya descontados los abonos
            // libres), para no mostrar la mensualidad original inflada.
            'creditInstallmentDue' => $creditInstallments->mapWithKeys(fn (CreditInstallment $installment) => [
                $installment->id => $this->creditSchedule->effectivePending($installment),
            ]),
            'paymentTotals' => $paymentTotals,
            'monthValue' => $start->format('Y-m'),
            'accounts' => $accounts,
            'creditAccounts' => $creditAccounts,
            'creditPurchases' => $creditPurchases,
            'expenseMovements' => $expenseMovements,
            'categories' => $this->categoriesFor($user, 'expense'),
            'people' => $this->peopleFor($user),
        ]);
    }

    private function creditInstallmentSummaries(Collection $creditInstallments): Collection
    {
        return $creditInstallments
            ->filter(fn (CreditInstallment $installment) => $installment->status !== 'paid')
            ->map(fn (CreditInstallment $installment) => [
                'installment' => $installment,
                'amount_due' => $this->creditSchedule->effectivePending($installment),
            ])
            ->filter(fn (array $row) => $row['amount_due'] > 0)
            ->groupBy(fn (array $row) => $row['installment']->creditPurchase?->account_id ?: 'none')
            ->map(function (Collection $rows) {
                /** @var CreditInstallment $first */
                $first = $rows->first()['installment'];
                $account = $first->creditPurchase?->account;
                $nextDueDate = $rows
                    ->map(fn (array $row) => $row['installment']->effectiveDueDate())
                    ->filter()
                    ->sortBy(fn (Carbon $date) => $date->timestamp)
                    ->first();

                return [
                    'name' => $account?->name ?? 'Sin acreedor',
                    'color' => $this->safeHexColor($account?->color),
                    'amount' => round($rows->sum('amount_due'), 2),
                    'count' => $rows->count(),
                    'next_due_date' => $nextDueDate,
                ];
            })
            ->sortByDesc('amount')
            ->values();
    }

    private function safeHexColor(?string $color): string
    {
        return is_string($color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1
            ? $color
            : '#22c55e';
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $data = $request->validate([
            'period_month' => ['required', 'date_format:Y-m'],
            'due_date' => ['nullable', 'date'],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'category_id' => ['nullable', 'integer', Rule::exists('finance_categories', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'person_id' => ['nullable', 'integer', Rule::exists('finance_people', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'notes' => ['nullable', 'string'],
            'is_automatic_charge' => ['sometimes', 'boolean'],
            'is_forced_charge_window' => ['sometimes', 'boolean'],
            'charge_window_before_days' => ['nullable', 'integer', 'min:0', 'max:7'],
            'charge_window_after_days' => ['nullable', 'integer', 'min:0', 'max:7'],
        ]);

        $flags = $this->classifyFlags($user, $data);
        $automaticCharge = $this->automaticChargeData($data);

        $payment = PlannedPayment::create(array_merge($data, $automaticCharge, [
            'user_id' => $user->id,
            'period_month' => FinanceMonth::parse($data['period_month'])->toDateString(),
            'status' => 'pending',
            'is_san_juan' => $flags['is_san_juan'],
        ]));

        $unified = $this->plannedSeries->linkNewCopy($payment);

        return back()->with('success', $unified
            ? 'La cuota ya aparece en Créditos; quedó unificada y se paga desde ahí.'
            : 'Pago planeado agregado.');
    }

    public function update(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Desvincula la mensualidad antes de editar este pago.');
        }

        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $data = $request->validate([
            'due_date' => ['nullable', 'date'],
            'name' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'category_id' => ['nullable', 'integer', Rule::exists('finance_categories', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'person_id' => ['nullable', 'integer', Rule::exists('finance_people', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'notes' => ['nullable', 'string'],
            'is_automatic_charge' => ['sometimes', 'boolean'],
            'is_forced_charge_window' => ['sometimes', 'boolean'],
            'charge_window_before_days' => ['nullable', 'integer', 'min:0', 'max:7'],
            'charge_window_after_days' => ['nullable', 'integer', 'min:0', 'max:7'],
        ]);

        $flags = $this->classifyFlags($user, $data);
        $automaticCharge = $this->automaticChargeData($data);
        $amount = round((float) $data['amount'], 2);
        $paidAmount = (float) $payment->paid_amount;

        if ($payment->status === 'paid') {
            $paidAmount = $amount;
        } elseif ($paidAmount > $amount) {
            $paidAmount = $amount;
        }

        $creditSync = DB::transaction(function () use ($payment, $data, $automaticCharge, $amount, $paidAmount, $flags) {
            $payment->update(array_merge($data, $automaticCharge, [
                'amount' => $amount,
                'paid_amount' => $paidAmount,
                'is_san_juan' => $flags['is_san_juan'] || (bool) $payment->is_san_juan,
            ]));

            return $this->syncGeneratedCreditFromPlannedPayment($payment);
        });

        $response = redirect()
            ->route('finance.planned.index', ['month' => $payment->period_month->format('Y-m')])
            ->with('success', 'Pago planeado actualizado.');

        if ($creditSync === 'synced') {
            $response->with('success', 'Pago planeado y crédito vinculado actualizados.');
        } elseif ($creditSync === 'has_payments') {
            $response->with('warning', 'El pago planeado cambió, pero el crédito vinculado ya tiene abonos. Ajusta también su total desde Créditos para no alterar pagos registrados.');
        }

        return $response;
    }

    public function previewCopyMonth(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(self::COPY_MONTH_RULES);
        $sourceMonth = FinanceMonth::parse($data['source_month']);
        $targetMonth = FinanceMonth::parse($data['target_month']);

        $inTarget = DB::table('finance_planned_payments as target')
            ->selectRaw('1')
            ->where('target.user_id', $user->id)
            ->whereDate('target.period_month', $targetMonth->toDateString())
            ->whereColumn('target.name', 'finance_planned_payments.name')
            ->limit(1);

        $payments = $this->copySourcePayments($user->id, $sourceMonth, $targetMonth)
            ->with('account:id,name')
            ->select('finance_planned_payments.*')
            ->selectSub($inTarget, 'already_in_target')
            ->get();

        foreach ($payments as $payment) {
            $payment->template_due_date = $this->copyDueDate($payment, $targetMonth);
        }

        return view('finance.planned.copy-preview', compact('sourceMonth', 'targetMonth', 'payments'));
    }

    public function copyMonth(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $data = $request->validate(self::COPY_MONTH_RULES + [
            'reviewed' => ['sometimes', 'accepted'],
            'selected' => ['required_with:reviewed', 'array', 'list', 'min:1'],
            'selected.*' => ['integer', 'min:1', 'distinct'],
            'drafts' => ['sometimes', 'array'],
        ], [
            'selected.required_with' => 'Selecciona al menos un pago para copiar.',
            'selected.min' => 'Selecciona al menos un pago para copiar.',
        ]);
        $sourceMonth = FinanceMonth::parse($data['source_month']);
        $targetMonth = FinanceMonth::parse($data['target_month']);
        $selected = $data['selected'] ?? null;

        $drafts = $selected === null ? [] : (Validator::make(
            ['drafts' => array_intersect_key($data['drafts'] ?? [], array_flip($selected))],
            [
                'drafts.*' => ['array:amount,due_date'],
                'drafts.*.amount' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999999999.99'],
                'drafts.*.due_date' => ['nullable', 'date_format:Y-m-d'],
            ],
            [
                'drafts.*.amount.*' => 'Escribe un importe válido, mayor a cero y con hasta dos decimales.',
                'drafts.*.due_date.date_format' => 'Escribe una fecha de vencimiento válida.',
            ],
        )->validate()['drafts'] ?? []);

        [$copied, $skipped] = DB::transaction(function () use ($user, $sourceMonth, $targetMonth, $selected, $drafts) {
            // Serializa las copias del mismo usuario para evitar duplicados al reintentar.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $source = $this->copySourcePayments($user->id, $sourceMonth, $targetMonth);
            if ($selected !== null) {
                $source->whereIn('id', $selected);
            }

            $payments = $source->lockForUpdate()->get();
            if ($selected !== null && $payments->count() !== count($selected)) {
                throw ValidationException::withMessages([
                    'selected' => 'Algún pago seleccionado ya no está disponible en el mes origen. Revisa la plantilla de nuevo.',
                ]);
            }

            $target = PlannedPayment::where('user_id', $user->id)
                ->whereDate('period_month', $targetMonth->toDateString());
            $copied = 0;
            $skipped = 0;
            foreach ($payments as $payment) {
                if ((clone $target)->where('name', $payment->name)->exists()) {
                    $skipped++;

                    continue;
                }

                $draft = $drafts[$payment->id] ?? [];
                $copy = PlannedPayment::create([
                    'user_id' => $user->id,
                    'period_month' => $targetMonth->toDateString(),
                    'due_date' => array_key_exists('due_date', $draft) ? $draft['due_date'] : $this->copyDueDate($payment, $targetMonth),
                    'name' => $payment->name,
                    'amount' => $draft['amount'] ?? $payment->amount,
                    'paid_amount' => 0,
                    'status' => 'pending',
                    'account_id' => $payment->account_id,
                    'category_id' => $payment->category_id,
                    'person_id' => $payment->person_id,
                    'is_credit' => $payment->is_credit,
                    'is_san_juan' => $payment->is_san_juan,
                    'is_automatic_charge' => $payment->is_automatic_charge,
                    'is_forced_charge_window' => $payment->is_forced_charge_window,
                    'charge_window_before_days' => $payment->charge_window_before_days,
                    'charge_window_after_days' => $payment->charge_window_after_days,
                    'notes' => $payment->notes,
                ]);

                $this->plannedSeries->linkNewCopy($copy);
                $copied++;
            }

            return [$copied, $skipped];
        });

        return redirect()
            ->route('finance.planned.index', ['month' => $targetMonth->format('Y-m')])
            ->with('success', "Flujo copiado: {$copied} pagos agregados, {$skipped} ya existentes en el destino.");
    }

    private function copySourcePayments(int $userId, Carbon $sourceMonth, Carbon $targetMonth): Builder
    {
        $payments = PlannedPayment::where('user_id', $userId)
            ->whereDate('period_month', $sourceMonth->toDateString())
            ->where('status', '!=', 'skipped')
            ->whereNull('credit_installment_id')
            ->orderByRaw('due_date is null, due_date asc')
            ->orderBy('name');

        if ($sourceMonth->copy()->addMonth()->lt($targetMonth)) {
            // Si se usa un mes antiguo, respeta lo que ocurrió después con el mismo concepto.
            $payments->where(function ($latest) use ($sourceMonth, $targetMonth) {
                $latest->from('finance_planned_payments as recent')
                    ->selectRaw("case when recent.status = 'skipped' or recent.credit_installment_id is not null then 0 else 1 end as eligible")
                    ->whereColumn('recent.user_id', 'finance_planned_payments.user_id')
                    ->whereColumn('recent.name', 'finance_planned_payments.name')
                    ->where('recent.period_month', '>=', $sourceMonth->toDateString())
                    ->where('recent.period_month', '<', $targetMonth->toDateString())
                    ->orderByDesc('recent.period_month')->orderByDesc('eligible')->limit(1);
            }, '=', 1);
        }

        return $payments;
    }

    private function copyDueDate(PlannedPayment $payment, Carbon $targetMonth): ?string
    {
        return $payment->due_date
            ? $targetMonth->copy()->day(min($payment->due_date->day, $targetMonth->daysInMonth))->toDateString()
            : null;
    }

    public function bulkAutomaticCharge(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => [
                'integer',
                Rule::exists('finance_planned_payments', 'id')->where(fn ($query) => $query->where('user_id', $user->id)),
            ],
            'bulk_action' => ['required', Rule::in(['set_forced_automatic', 'set_automatic_only', 'clear_automatic'])],
            'charge_window_before_days' => ['nullable', 'integer', 'min:0', 'max:7'],
            'charge_window_after_days' => ['nullable', 'integer', 'min:0', 'max:7'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $values = match ($data['bulk_action']) {
            'set_forced_automatic' => [
                'is_automatic_charge' => true,
                'is_forced_charge_window' => true,
                'charge_window_before_days' => (int) ($data['charge_window_before_days'] ?? 0),
                'charge_window_after_days' => (int) ($data['charge_window_after_days'] ?? 0),
            ],
            'set_automatic_only' => [
                'is_automatic_charge' => true,
                'is_forced_charge_window' => false,
                'charge_window_before_days' => 0,
                'charge_window_after_days' => 0,
            ],
            default => [
                'is_automatic_charge' => false,
                'is_forced_charge_window' => false,
                'charge_window_before_days' => 0,
                'charge_window_after_days' => 0,
            ],
        };

        $updated = PlannedPayment::where('user_id', $user->id)
            ->whereIn('id', $data['ids'])
            ->update($values);

        $month = $data['month']
            ?? PlannedPayment::where('user_id', $user->id)
                ->whereIn('id', $data['ids'])
                ->orderBy('period_month')
                ->value('period_month');

        $monthValue = $month ? Carbon::parse($month)->format('Y-m') : now()->format('Y-m');

        return redirect()
            ->route('finance.planned.index', ['month' => $monthValue])
            ->with('success', "Se actualizaron {$updated} pagos planeados.");
    }

    public function markPaid(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Este pago ya está vinculado con una mensualidad.');
        }

        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where('user_id', $payment->user_id)],
        ]);

        return DB::transaction(function () use ($payment, $data) {
            $payment = PlannedPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->credit_installment_id || $payment->status === 'paid' || $payment->movement_id) {
                return back()->with('error', 'El pago ya se registró o está vinculado. Revisa sus acciones antes de volver a pagar.');
            }

            $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();
            // Cuenta de donde salió el dinero: la elegida al pagar o, si no, la del
            // pago planeado. Sin cuenta el egreso no se puede conciliar en cortes.
            $accountId = $data['account_id'] ?? $payment->account_id;
            $remaining = max(0, (float) $payment->amount - (float) $payment->paid_amount);

            $movement = null;

            if ($remaining > 0) {
                $movement = Movement::create([
                    'user_id' => $payment->user_id,
                    'happened_on' => $paidOn->toDateString(),
                    'movement_type' => 'expense',
                    'amount' => $remaining,
                    'description' => 'Pago planeado: '.$payment->name,
                    'account_id' => $accountId,
                    'category_id' => $payment->category_id,
                    'person_id' => $payment->person_id,
                    'is_san_juan' => $payment->is_san_juan,
                    'source' => 'planned_payment',
                ]);
            }

            $payment->update([
                'status' => 'paid',
                'paid_amount' => $payment->amount,
                'paid_on' => $paidOn->toDateString(),
                'movement_id' => $movement?->id ?? $payment->movement_id,
                'credit_purchase_id' => null,
                'is_credit' => false,
            ]);

            return back()->with('success', 'Pago marcado como pagado.');
        });
    }

    public function markPaidWithCredit(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        $user = $request->user();
        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'credit_purchase_id' => ['nullable', 'integer', Rule::exists('finance_credit_purchases', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
        ]);

        return $this->coverWithCredit($payment, function (PlannedPayment $payment) use ($user, $data) {
            $credit = ! empty($data['credit_purchase_id'])
                ? CreditPurchase::where('user_id', $user->id)->findOrFail($data['credit_purchase_id'])
                : null;
            $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();
            $accountId = $data['account_id'] ?? $credit?->account_id ?? $payment->account_id;

            $payment->update([
                'status' => 'paid',
                'paid_amount' => $payment->amount,
                'paid_on' => $paidOn->toDateString(),
                'account_id' => $accountId,
                'credit_purchase_id' => $credit?->id,
                'movement_id' => null,
                'is_credit' => true,
            ]);

            return redirect()
                ->route('finance.planned.index', ['month' => $payment->period_month->format('Y-m')])
                ->with('success', 'Pago marcado como cubierto con credito. La deuda queda en la seccion de creditos.');
        });
    }

    public function markPaidWithNewCredit(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        $user = $request->user();
        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'months' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        return $this->coverWithCredit($payment, function (PlannedPayment $payment) use ($user, $data) {
            $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();
            $months = (int) ($data['months'] ?? 1);
            $accountId = $data['account_id'] ?? $payment->account_id;
            $total = round((float) $payment->amount, 2);

            // Por defecto la primera mensualidad cae en el mes/día del pago planeado.
            $firstMonth = $payment->period_month->copy()->startOfMonth();
            $dueDay = $payment->due_date?->day;

            // Si la tarjeta tiene ciclo configurado (corte/pago), calcula la fecha real
            // de pago con ese ciclo, igual que la creacion normal de creditos. Asi un
            // cargo hecho despues del corte se va al estado de cuenta del mes siguiente.
            $account = $accountId ? Account::where('user_id', $user->id)->find($accountId) : null;
            if ($account && $account->hasCreditCycle()) {
                $due = $account->firstDueDateFor($paidOn->copy());
                if ($due) {
                    $firstMonth = $due->copy()->startOfMonth();
                    $dueDay = (int) $due->day;
                }
            }

            $credit = CreditPurchase::create([
                'user_id' => $user->id,
                'purchase_date' => $paidOn->toDateString(),
                'name' => $payment->name,
                'total_amount' => $total,
                'months' => $months,
                'first_due_month' => $firstMonth->toDateString(),
                'due_day' => $dueDay,
                'account_id' => $accountId,
                'category_id' => $payment->category_id,
                'status' => 'active',
                'notes' => 'Generado desde flujo planeado: '.$payment->name,
            ]);

            $this->createInstallmentsForCredit($credit, $total, $months, $firstMonth, $dueDay);

            $payment->update([
                'status' => 'paid',
                'paid_amount' => $payment->amount,
                'paid_on' => $paidOn->toDateString(),
                'account_id' => $accountId,
                'credit_purchase_id' => $credit->id,
                'movement_id' => null,
                'is_credit' => true,
            ]);

            return redirect()
                ->route('finance.planned.index', ['month' => $payment->period_month->format('Y-m')])
                ->with('success', 'Credito "'.$credit->name.'" creado y pago cubierto. La deuda quedo en la seccion de creditos.');
        });
    }

    private function coverWithCredit(PlannedPayment $payment, callable $cover)
    {
        return DB::transaction(function () use ($payment, $cover) {
            $current = PlannedPayment::where('user_id', $payment->user_id)
                ->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($current->credit_installment_id) {
                return back()->with('error', 'Desvincula primero la mensualidad de este pago.');
            }
            if ($current->movement_id) {
                return back()->with('error', 'El pago ya tiene un movimiento real vinculado.');
            }
            // Una plantilla puede heredar la marca de crédito sin estar aún cubierta.
            if ($current->credit_purchase_id || ($current->is_credit && $current->status === 'paid')) {
                return back()->with('error', 'Este pago ya se cubrió con crédito. Revísalo antes de volver a pagar.');
            }

            return $cover($current);
        });
    }

    /**
     * Reparte el total en mensualidades iguales (el ultimo absorbe el redondeo),
     * igual que la creacion normal de creditos.
     */
    private function createInstallmentsForCredit(CreditPurchase $credit, float $total, int $months, Carbon $firstMonth, ?int $dueDay): void
    {
        $base = round($total / $months, 2);
        $created = 0.0;

        for ($index = 1; $index <= $months; $index++) {
            $period = $firstMonth->copy()->addMonths($index - 1);
            $amount = $index === $months ? round($total - $created, 2) : $base;
            $created += $amount;
            $dueDate = $dueDay
                ? $period->copy()->day(min($dueDay, $period->daysInMonth))->toDateString()
                : null;

            CreditInstallment::create([
                'credit_purchase_id' => $credit->id,
                'user_id' => $credit->user_id,
                'period_month' => $period->toDateString(),
                'due_date' => $dueDate,
                'installment_number' => $index,
                'amount' => $amount,
                'paid_amount' => 0,
                'status' => 'pending',
            ]);
        }
    }

    /**
     * Los créditos creados con "Pagar con crédito nuevo" pertenecen al pago
     * planeado que los originó. Si después se corrige el monto, conserva ambos
     * registros y sus mensualidades en sincronía mientras todavía no haya
     * abonos reales que debamos respetar.
     */
    private function syncGeneratedCreditFromPlannedPayment(PlannedPayment $payment): string
    {
        if (! $payment->is_credit || ! $payment->credit_purchase_id) {
            return 'not_applicable';
        }

        $credit = CreditPurchase::where('user_id', $payment->user_id)
            ->whereKey($payment->credit_purchase_id)
            ->lockForUpdate()
            ->first();

        if (! $credit || ! str_starts_with((string) $credit->notes, 'Generado desde flujo planeado:')) {
            return 'not_applicable';
        }

        $usedByOtherPayment = PlannedPayment::where('credit_purchase_id', $credit->id)
            ->where('id', '!=', $payment->id)
            ->exists();

        if ($usedByOtherPayment) {
            return 'not_applicable';
        }

        $amount = round((float) $payment->amount, 2);
        $amountChanged = abs((float) $credit->total_amount - $amount) > 0.004;
        $hasPayments = $credit->installments()->where('paid_amount', '>', 0)->exists()
            || $credit->freePayments()->exists();

        if ($amountChanged && $hasPayments) {
            return 'has_payments';
        }

        $credit->update([
            'name' => $payment->name,
            'total_amount' => $amount,
            'account_id' => $payment->account_id,
            'category_id' => $payment->category_id,
            'notes' => 'Generado desde flujo planeado: '.$payment->name,
        ]);

        if ($amountChanged) {
            $this->syncGeneratedCreditInstallments($credit, $amount);
        }

        return 'synced';
    }

    private function syncGeneratedCreditInstallments(CreditPurchase $credit, float $total): void
    {
        $months = max(1, (int) $credit->months);
        $firstMonth = $credit->first_due_month?->copy()->startOfMonth()
            ?? Carbon::parse($credit->purchase_date)->startOfMonth();
        $dueDay = $credit->due_day ? (int) $credit->due_day : null;
        $base = round($total / $months, 2);
        $created = 0.0;

        for ($index = 1; $index <= $months; $index++) {
            $period = $firstMonth->copy()->addMonths($index - 1);
            $amount = $index === $months ? round($total - $created, 2) : $base;
            $created += $amount;
            $dueDate = $dueDay
                ? $period->copy()->day(min($dueDay, $period->daysInMonth))->toDateString()
                : null;

            CreditInstallment::updateOrCreate(
                [
                    'credit_purchase_id' => $credit->id,
                    'installment_number' => $index,
                ],
                [
                    'user_id' => $credit->user_id,
                    'period_month' => $period->toDateString(),
                    'due_date' => $dueDate,
                    'amount' => $amount,
                    'paid_amount' => 0,
                    'paid_on' => null,
                    'status' => 'pending',
                    'movement_id' => null,
                ]
            );
        }

        $credit->installments()
            ->where('installment_number', '>', $months)
            ->delete();

        $this->creditSchedule->flush($credit->id);
    }

    private function automaticChargeData(array $data): array
    {
        $forcedWindow = (bool) ($data['is_forced_charge_window'] ?? false);
        $automaticCharge = (bool) ($data['is_automatic_charge'] ?? false) || $forcedWindow;

        return [
            'is_automatic_charge' => $automaticCharge,
            'is_forced_charge_window' => $forcedWindow,
            'charge_window_before_days' => (int) ($data['charge_window_before_days'] ?? 0),
            'charge_window_after_days' => (int) ($data['charge_window_after_days'] ?? 0),
        ];
    }

    private function assignedExpenses(int $userId): Builder
    {
        return PlannedPayment::where('user_id', $userId)
            ->whereNotNull('movement_id')->select('movement_id');
    }

    public function link(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        [$start, $end] = $this->summaryService->monthRange($payment->period_month->format('Y-m'));

        $movements = Movement::with(['account', 'category', 'person'])
            ->where('user_id', $user->id)
            ->where('movement_type', 'expense')
            ->whereNotIn('id', $this->assignedExpenses($user->id))
            ->whereBetween('happened_on', [$start->toDateString(), $end->copy()->endOfDay()->toDateTimeString()])
            ->orderByDesc('happened_on')
            ->orderByDesc('id')
            ->get()
            ->sortBy(function (Movement $movement) use ($payment) {
                $amountDistance = abs((float) $movement->amount - (float) $payment->amount);
                $dateDistance = $payment->due_date
                    ? abs($movement->happened_on->diffInDays($payment->due_date, false))
                    : 0;

                return str_pad((string) round($amountDistance * 100), 12, '0', STR_PAD_LEFT)
                    .str_pad((string) $dateDistance, 6, '0', STR_PAD_LEFT)
                    .$movement->happened_on->format('Ymd');
            })
            ->values();

        return view('finance.planned.link', [
            'payment' => $payment->load(['account', 'category', 'person', 'movement']),
            'movements' => $movements,
            'monthValue' => $start->format('Y-m'),
        ]);
    }

    public function linkMovement(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Desvincula primero la mensualidad de este pago.');
        }

        $data = $request->validate([
            'movement_id' => [
                'required',
                'integer',
                Rule::exists('finance_movements', 'id')->where(fn ($query) => $query
                    ->where('user_id', $request->user()->id)
                    ->where('movement_type', 'expense')),
            ],
        ]);

        return DB::transaction(function () use ($request, $payment, $data) {
            $payment = PlannedPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $movement = Movement::where('user_id', $request->user()->id)
                ->where('movement_type', 'expense')
                ->lockForUpdate()->findOrFail($data['movement_id']);

            if ($payment->credit_installment_id || $payment->movement_id || $payment->credit_purchase_id) {
                return back()->with('error', 'Este pago ya tiene un vínculo. Revísalo antes de cambiarlo.');
            }
            if ($this->assignedExpenses($payment->user_id)->where('movement_id', $movement->id)->exists()) {
                return back()->with('error', 'Este egreso ya está vinculado a otro pago planeado.');
            }

            $payment->update([
                'status' => 'paid',
                'paid_amount' => $payment->amount,
                'paid_on' => $movement->happened_on->toDateString(),
                'movement_id' => $movement->id,
                'credit_purchase_id' => null,
                'is_credit' => false,
            ]);

            return redirect()
                ->route('finance.planned.index', ['month' => $payment->period_month->format('Y-m')])
                ->with('success', 'Pago vinculado con el movimiento real.');
        });
    }

    public function linkInstallment(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'credit_installment_id' => ['required', 'integer', Rule::exists('finance_credit_installments', 'id')
                ->where(fn ($query) => $query->where('user_id', $request->user()->id))],
        ]);

        $result = DB::transaction(function () use ($payment, $data) {
            $payment = PlannedPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $installment = CreditInstallment::with('creditPurchase')
                ->where('user_id', $payment->user_id)
                ->whereKey($data['credit_installment_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->credit_installment_id === $installment->id) {
                return 'already_linked';
            }

            if ($payment->credit_installment_id || $payment->credit_purchase_id
                || ($payment->is_credit && $payment->status === 'paid')
                || ! $payment->period_month?->isSameMonth($installment->period_month)
                || PlannedPayment::where('credit_installment_id', $installment->id)->exists()) {
                return 'invalid';
            }

            $plannedPaid = $payment->status === 'paid';
            $creditPaid = $installment->status === 'paid';
            $bothPending = ! $plannedPaid && ! $creditPaid;
            if ($plannedPaid && $creditPaid) {
                return 'invalid';
            }

            if ($bothPending) {
                if (! in_array($payment->status, ['pending', 'overdue'], true)
                    || ! in_array($installment->status, ['pending', 'overdue'], true)
                    || $payment->movement_id || $installment->movement_id
                    || (float) $payment->paid_amount > 0 || (float) $installment->paid_amount > 0
                    || abs((float) $payment->amount - (float) $installment->amount) >= 0.005
                    || abs($this->creditSchedule->effectivePending($installment) - (float) $payment->amount) >= 0.005) {
                    return 'invalid';
                }

                $payment->update(['credit_installment_id' => $installment->id, 'is_credit' => false]);

                return 'linked_pending';
            }

            $movementId = $plannedPaid ? $payment->movement_id : $installment->movement_id;
            $movement = $movementId ? Movement::where('user_id', $payment->user_id)
                ->whereKey($movementId)->lockForUpdate()->first() : null;
            $expectedSource = $plannedPaid ? 'planned_payment' : 'credit_installment';

            if (! $movement || $movement->movement_type !== 'expense' || $movement->source !== $expectedSource
                || abs((float) $movement->amount - (float) $payment->amount) >= 0.005
                || abs((float) $installment->amount - (float) $payment->amount) >= 0.005
                || ($plannedPaid && abs((float) $payment->paid_amount - (float) $payment->amount) >= 0.005)
                || ($plannedPaid && (float) $installment->paid_amount > 0)
                || ($creditPaid && abs((float) $installment->paid_amount - (float) $installment->amount) >= 0.005)) {
                return 'invalid';
            }

            if (CreditInstallment::where('movement_id', $movement->id)->whereKeyNot($installment->id)->exists()
                || PlannedPayment::where('movement_id', $movement->id)->whereKeyNot($payment->id)->exists()) {
                return 'invalid';
            }

            if ($plannedPaid) {
                $this->creditSchedule->flush($installment->credit_purchase_id);
                if (abs($this->creditSchedule->effectivePending($installment) - (float) $payment->amount) >= 0.005) {
                    return 'invalid';
                }

                $installment->update([
                    'status' => 'paid',
                    'paid_amount' => $installment->amount,
                    'paid_on' => $movement->happened_on->toDateString(),
                    'movement_id' => $movement->id,
                ]);
                $this->creditSchedule->flush($installment->credit_purchase_id);
                $this->freePayments->syncCreditStatus($installment->creditPurchase);
            } else {
                $payment->update([
                    'status' => 'paid',
                    'paid_amount' => $payment->amount,
                    'paid_on' => $movement->happened_on->toDateString(),
                    'movement_id' => $movement->id,
                ]);
            }

            $payment->update(['credit_installment_id' => $installment->id]);

            return 'linked';
        });

        $future = in_array($result, ['linked', 'linked_pending', 'already_linked'], true)
            ? $this->plannedSeries->linkFuture($payment)
            : 0;

        return back()->with($result === 'invalid' ? 'error' : 'success', match ($result) {
            'linked' => 'Pago y mensualidad vinculados al mismo egreso; no se creó otro movimiento.',
            'linked_pending' => 'Pago planeado y mensualidad unificados. Paga la cuota desde Créditos.',
            'already_linked' => 'Este pago ya está vinculado con la mensualidad.',
            default => 'No se pueden vincular: revisa mes, monto, estado y movimiento real de ambos registros.',
        }.($future ? " También se unificaron {$future} pagos futuros." : ''));
    }

    public function unlinkInstallment(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        $result = DB::transaction(function () use ($payment) {
            $payment = PlannedPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $installment = $payment->credit_installment_id
                ? CreditInstallment::where('user_id', $payment->user_id)
                    ->whereKey($payment->credit_installment_id)->lockForUpdate()->first()
                : null;

            if (! $installment) {
                return false;
            }

            if (! $payment->movement_id && ! $installment->movement_id
                && in_array($payment->status, ['pending', 'overdue'], true)
                && in_array($installment->status, ['pending', 'overdue'], true)) {
                $payment->update(['credit_installment_id' => null]);

                return true;
            }

            if (! $payment->movement_id || $payment->movement_id !== $installment->movement_id) {
                return false;
            }

            $movement = Movement::where('user_id', $payment->user_id)->find($payment->movement_id);
            if (! $movement) {
                return false;
            }

            if ($movement->source === 'planned_payment') {
                $installment->update(['status' => 'pending', 'paid_amount' => 0, 'paid_on' => null, 'movement_id' => null]);
                $this->creditSchedule->flush($installment->credit_purchase_id);
                $this->freePayments->syncCreditStatus($installment->creditPurchase);
            } elseif ($movement->source === 'credit_installment') {
                $payment->update(['status' => 'pending', 'paid_amount' => 0, 'paid_on' => null, 'movement_id' => null]);
            } else {
                return false;
            }

            $payment->update(['credit_installment_id' => null]);

            return true;
        });

        return back()->with($result ? 'success' : 'error', $result
            ? 'Vínculo quitado; el egreso original se conserva en su origen.'
            : 'No se pudo desvincular sin alterar un registro de pago.');
    }

    public function markRegistered(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Este pago ya está vinculado con una mensualidad.');
        }

        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
        ]);

        $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();

        $payment->update([
            'status' => 'paid',
            'paid_amount' => $payment->amount,
            'paid_on' => $paidOn->toDateString(),
            'credit_purchase_id' => null,
            'is_credit' => false,
        ]);

        return back()->with('success', 'Pago marcado como ya registrado.');
    }

    public function revert(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Desvincula primero la mensualidad; así conservas el egreso original.');
        }

        if (! in_array($payment->status, ['paid', 'skipped'], true)) {
            return back()->with('error', 'Este pago ya esta pendiente; no hay nada que revertir.');
        }

        $notes = [];

        DB::transaction(function () use ($payment, &$notes) {
            // Movimiento generado al marcar como pagado: se elimina. Si era un
            // movimiento real vinculado (capturado aparte), solo se desvincula.
            if ($payment->movement_id) {
                $movement = Movement::where('user_id', $payment->user_id)->lockForUpdate()->find($payment->movement_id);
                $shared = $movement && (PlannedPayment::where('movement_id', $movement->id)
                    ->whereKeyNot($payment->id)->exists()
                    || CreditInstallment::where('movement_id', $movement->id)->exists());

                if ($movement && ! $shared && $movement->source === 'planned_payment') {
                    $movement->delete();
                    $notes[] = 'se elimino el movimiento de gasto generado';
                } else {
                    $notes[] = 'se desvinculo el movimiento real (no se elimino)';
                }
            }

            // Credito creado automaticamente desde este pago: se elimina junto
            // con sus mensualidades, siempre que no tenga abonos ni lo use otro
            // pago planeado. Un credito preexistente solo se desvincula.
            if ($payment->credit_purchase_id) {
                $credit = $payment->creditPurchase;

                $wasGeneratedFromPlanned = $credit
                    && str_starts_with((string) $credit->notes, 'Generado desde flujo planeado:');
                $hasPayments = $credit
                    && ($credit->installments()->where('paid_amount', '>', 0)->exists()
                        || $credit->freePayments()->exists());
                $usedByOtherPayment = $credit
                    && PlannedPayment::where('credit_purchase_id', $credit->id)
                        ->where('id', '!=', $payment->id)
                        ->exists();

                if ($credit && $wasGeneratedFromPlanned && ! $hasPayments && ! $usedByOtherPayment) {
                    $credit->installments()->delete();
                    $credit->delete();
                    $notes[] = 'se elimino el credito "'.$credit->name.'" y sus mensualidades';
                } elseif ($credit) {
                    $notes[] = 'se desvinculo el credito "'.$credit->name.'" (revisalo en la seccion de creditos)';
                }
            }

            $payment->update([
                'status' => 'pending',
                'paid_amount' => 0,
                'paid_on' => null,
                'movement_id' => null,
                'credit_purchase_id' => null,
                'is_credit' => false,
            ]);
        });

        $message = 'Pago revertido a pendiente'.($notes !== [] ? '; '.implode(' y ', $notes) : '').'.';

        return back()->with('success', $message);
    }

    public function skip(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Desvincula primero la mensualidad de este pago.');
        }

        $payment->update(['status' => 'skipped']);

        return back()->with('success', 'Pago omitido este mes.');
    }

    public function destroy(Request $request, PlannedPayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);

        if ($payment->credit_installment_id) {
            return back()->with('error', 'Desvincula primero la mensualidad de este pago.');
        }

        $snapshot = DB::transaction(function () use ($request, $payment) {
            $snapshot = $this->deleteSnapshots->captureBeforeDelete($request->user(), $payment, 'planned_payment');
            $payment->delete();

            return $snapshot;
        });

        return back()
            ->with('success', 'Pago eliminado del flujo.')
            ->with('undo_delete', [
                'token' => $snapshot->token,
                'label' => 'Deshacer',
                'expires_at' => $snapshot->expires_at->toDateTimeString(),
            ]);
    }
}
