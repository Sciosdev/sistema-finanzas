<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Finance\Concerns\PreparesFinanceData;
use App\Models\Finance\Account;
use App\Models\Finance\CardRefund;
use App\Models\Finance\CreditPaymentCorrection;
use App\Models\Finance\CreditFreePayment;
use App\Models\Finance\CreditInstallment;
use App\Models\Finance\CreditPurchase;
use App\Models\Finance\Movement;
use App\Models\Finance\PlannedPayment;
use App\Services\Finance\CreditEffectiveScheduleService;
use App\Services\Finance\CardRefundService;
use App\Services\Finance\CreditFreePaymentService;
use App\Services\Finance\CreditPlannedSeriesService;
use App\Services\Finance\FinanceCatalogService;
use App\Services\Finance\FinanceCutSuggestionService;
use App\Services\Finance\FinanceDeletionSnapshotService;
use App\Support\FinanceMonth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreditPurchaseController extends Controller
{
    use PreparesFinanceData;

    public function __construct(
        private readonly FinanceCatalogService $catalogs,
        private readonly FinanceDeletionSnapshotService $deleteSnapshots,
        private readonly CreditFreePaymentService $freePayments,
        private readonly FinanceCutSuggestionService $cutSuggestions,
        private readonly CreditEffectiveScheduleService $schedule,
        private readonly CreditPlannedSeriesService $plannedSeries,
        private readonly CardRefundService $cardRefunds,
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $credits = CreditPurchase::with([
            'account',
            'category',
            'freePayments.movement',
            'installments' => fn ($query) => $query->with(['movement', 'plannedPayment'])->orderBy('installment_number'),
        ])
            ->where('user_id', $user->id)
            ->orderByDesc('purchase_date')
            ->get();

        $this->attachInstallmentParents($credits);

        $creditTotals = $credits->mapWithKeys(fn (CreditPurchase $credit) => [
            $credit->id => $this->freePayments->totals($credit, true),
        ]);
        $currentMonth = now()->startOfMonth();
        $nextMonth = $currentMonth->copy()->addMonth();
        $creditorSummaries = $this->creditorSummaries($credits, $creditTotals, $currentMonth, $nextMonth);
        $paymentAccountDefaults = $credits->mapWithKeys(function (CreditPurchase $credit) {
            $lastPaid = $credit->installments
                ->filter(fn (CreditInstallment $installment) => $installment->status === 'paid' && $installment->movement?->account_id)
                ->sortByDesc(fn (CreditInstallment $installment) => $installment->paid_on?->timestamp ?? 0)
                ->first();

            return [$credit->id => $lastPaid?->movement?->account_id ?? $credit->account_id];
        });
        $creditorsWithLimit = collect($creditorSummaries)->filter(fn ($creditor) => ! is_null($creditor['credit_limit'] ?? null));
        $creditLineSummary = [
            'has_limits' => $creditorsWithLimit->isNotEmpty(),
            'limit' => round($creditorsWithLimit->sum('credit_limit'), 2),
            'used' => round($creditorsWithLimit->sum('used'), 2),
            'available' => round($creditorsWithLimit->sum('available'), 2),
            'cards' => $creditorsWithLimit->count(),
        ];
        // Dinero disponible real de hoy (misma base conciliada que el Planificador
        // y los cortes): sirve para el "Te quedas con" del pago por selección.
        $activeAccounts = Account::where('user_id', $user->id)
            ->where('is_active', true)
            ->get();
        $availableCash = round(
            collect($this->cutSuggestions->expectedBalances($user, $activeAccounts, today()))
                ->sum(fn ($row) => (float) ($row['expected'] ?? 0)),
            2
        );

        // Calendario efectivo por crédito: cuánto abono libre le tocó a cada
        // mensualidad, cuánto queda realmente por pagar de cada una y cuál es la
        // siguiente que se puede abonar (que es también el tope del abono).
        $creditSchedules = $credits->mapWithKeys(fn (CreditPurchase $credit) => [
            $credit->id => [
                'free_applied' => $this->schedule->allocationFor($credit),
                'effective' => $this->schedule->effectivePendingFor($credit),
                'next_installment_id' => $this->schedule->nextPayableInstallment($credit)?->id,
                'max_free_payment' => $this->schedule->maxFreePayment($credit),
            ],
        ]);

        $summary = $this->creditSummary($credits, $creditTotals, $currentMonth, $nextMonth);
        $summaryWithoutOnix = $this->creditSummary(
            $credits->reject(fn (CreditPurchase $credit) => $this->isOnixCredit($credit))->values(),
            $creditTotals,
            $currentMonth,
            $nextMonth
        );

        return view('finance.credits.index', [
            'credits' => $credits,
            'cardRefunds' => CardRefund::with(['account', 'originalPurchase', 'allocations.targetInstallment.creditPurchase'])
                ->where('user_id', $user->id)->orderByDesc('received_on')->get(),
            'paymentCorrections' => CreditPaymentCorrection::where('user_id', $user->id)->latest()->get(),
            'creditTotals' => $creditTotals,
            'creditSchedules' => $creditSchedules,
            'creditorSummaries' => $creditorSummaries,
            'paymentAccountDefaults' => $paymentAccountDefaults,
            'creditLineSummary' => $creditLineSummary,
            'summary' => $summary,
            'summaryWithoutOnix' => $summaryWithoutOnix,
            'availableCash' => $availableCash,
            'currentMonthLabel' => $currentMonth->format('Y-m'),
            'nextMonthLabel' => $nextMonth->format('Y-m'),
            'expandedCreditId' => $credits->contains('id', $request->integer('credit')) ? $request->integer('credit') : null,
            'accounts' => $this->accountsFor($user),
            'categories' => $this->categoriesFor($user, 'expense'),
        ]);
    }

    public function details(Request $request, CreditPurchase $credit)
    {
        abort_unless($credit->user_id === $request->user()->id, 403);

        $credit->load([
            'account', 'category', 'freePayments.movement.account',
            'installments' => fn ($query) => $query->with(['movement', 'plannedPayment'])->orderBy('installment_number'),
        ]);
        $this->attachInstallmentParents(collect([$credit]));
        $lastPaid = $credit->installments
            ->filter(fn (CreditInstallment $installment) => $installment->status === 'paid' && $installment->movement?->account_id)
            ->sortByDesc(fn (CreditInstallment $installment) => $installment->paid_on?->timestamp ?? 0)
            ->first();

        return response()->view('finance.credits.details', [
            'credit' => $credit,
            'accounts' => $this->accountsFor($request->user()),
            'categories' => $this->categoriesFor($request->user(), 'expense'),
            'paymentAccountDefaults' => [$credit->id => $lastPaid?->movement?->account_id ?? $credit->account_id],
            'creditSchedules' => [$credit->id => [
                'free_applied' => $this->schedule->allocationFor($credit),
                'effective' => $this->schedule->effectivePendingFor($credit),
                'max_free_payment' => $this->schedule->maxFreePayment($credit),
            ]],
        ])->header('X-Finance-Credit-Details', (string) $credit->id)
            ->header('Cache-Control', 'private, no-store');
    }

    private function attachInstallmentParents($credits): void
    {
        foreach ($credits as $credit) {
            foreach ($credit->installments as $installment) {
                $installment->setRelation('creditPurchase', $credit);
            }
        }
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $data = $this->applyCardCycle($user, $this->creditData($request, $user));
        $amounts = $this->creditAmounts($data);

        $credit = CreditPurchase::create([
            'user_id' => $user->id,
            'purchase_date' => $data['purchase_date'],
            'name' => $data['name'],
            'total_amount' => $amounts['total'],
            'months' => $data['months'],
            'first_due_month' => FinanceMonth::parse($data['first_due_month'])->toDateString(),
            'due_day' => $data['due_day'] ?? null,
            'planned_payment_day' => $data['planned_payment_day'] ?? null,
            'account_id' => $data['account_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->syncInstallments(
            $credit,
            $amounts['total'],
            (int) $data['months'],
            FinanceMonth::parse($data['first_due_month']),
            $data['due_day'] ?? null,
            $amounts['monthly']
        );

        return back()->with('success', 'Crédito creado con mensualidades.');
    }

    public function storeManual(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $data = $request->validate([
            'manual.purchase_date' => ['required', 'date'],
            'manual.name' => ['required', 'string', 'max:255'],
            'manual.account_id' => ['required', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'manual.category_id' => ['nullable', 'integer', Rule::exists('finance_categories', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'manual.notes' => ['nullable', 'string'],
            'manual.installments' => ['required', 'array', 'min:1', 'max:60'],
            'manual.installments.*.due_date' => ['required', 'date'],
            'manual.installments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'manual.installments.*.notes' => ['nullable', 'string'],
        ], [
            'manual.account_id.required' => 'Selecciona la cuenta o acreedor del crédito.',
            'manual.installments.required' => 'Agrega por lo menos una mensualidad.',
            'manual.installments.min' => 'Agrega por lo menos una mensualidad.',
            'manual.installments.*.due_date.required' => 'Cada mensualidad necesita su fecha exacta de pago.',
            'manual.installments.*.amount.required' => 'Cada mensualidad necesita un monto.',
        ]);

        $manual = $data['manual'];
        $installments = collect($manual['installments'])
            ->map(fn (array $installment) => [
                'due_date' => Carbon::parse($installment['due_date'])->startOfDay(),
                'amount' => round((float) $installment['amount'], 2),
                'notes' => $installment['notes'] ?? null,
            ])
            ->sortBy(fn (array $installment) => $installment['due_date']->format('Y-m-d'))
            ->values();

        DB::transaction(function () use ($user, $manual, $installments) {
            $firstDueDate = $installments->first()['due_date'];
            $total = round($installments->sum('amount'), 2);

            $credit = CreditPurchase::create([
                'user_id' => $user->id,
                'purchase_date' => $manual['purchase_date'],
                'name' => $manual['name'],
                'total_amount' => $total,
                'months' => $installments->count(),
                'first_due_month' => $firstDueDate->copy()->startOfMonth()->toDateString(),
                'due_day' => null,
                'is_manual_schedule' => true,
                'account_id' => $manual['account_id'],
                'category_id' => $manual['category_id'] ?? null,
                'notes' => $manual['notes'] ?? null,
            ]);

            foreach ($installments as $index => $installment) {
                CreditInstallment::create([
                    'credit_purchase_id' => $credit->id,
                    'user_id' => $user->id,
                    'period_month' => $installment['due_date']->copy()->startOfMonth()->toDateString(),
                    'due_date' => $installment['due_date']->toDateString(),
                    'installment_number' => $index + 1,
                    'amount' => $installment['amount'],
                    'paid_amount' => 0,
                    'status' => 'pending',
                    'notes' => $installment['notes'],
                ]);
            }
        });

        return back()->with('success', 'Crédito manual creado con sus fechas y montos exactos.');
    }

    public function update(Request $request, CreditPurchase $credit)
    {
        abort_unless($credit->user_id === $request->user()->id, 403);

        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        if ($credit->is_manual_schedule) {
            $data = $this->manualCreditMetadataData($request, $user);
            if ((int) $data['account_id'] !== (int) $credit->account_id) {
                $this->guardRefundedCredit($credit);
            }

            $credit->update([
                'purchase_date' => $data['purchase_date'],
                'name' => $data['name'],
                'account_id' => $data['account_id'],
                'category_id' => $data['category_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            return back()->with('success', 'Datos generales actualizados; el calendario manual quedó intacto.');
        }

        if (PlannedPayment::whereIn('credit_installment_id', $credit->installments()->select('id'))->exists()) {
            return back()->with('error', 'Desvincula los pagos planeados de las mensualidades antes de cambiar el calendario del crédito.');
        }

        $this->guardRefundedCredit($credit);
        $data = $this->applyCardCycle($user, $this->creditData($request, $user));
        $amounts = $this->creditAmounts($data);

        $credit->update([
            'purchase_date' => $data['purchase_date'],
            'name' => $data['name'],
            'total_amount' => $amounts['total'],
            'months' => $data['months'],
            'first_due_month' => FinanceMonth::parse($data['first_due_month'])->toDateString(),
            'due_day' => $data['due_day'] ?? null,
            'account_id' => $data['account_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
        ]);

        $this->syncInstallments(
            $credit,
            $amounts['total'],
            (int) $data['months'],
            FinanceMonth::parse($data['first_due_month']),
            $data['due_day'] ?? null,
            $amounts['monthly']
        );
        $this->refreshCreditStatus($credit);

        return back()->with('success', 'Crédito actualizado.');
    }

    public function recalculateDueDates(Request $request)
    {
        $user = $request->user();
        $this->catalogs->ensureForUser($user);

        $credits = CreditPurchase::with(['account', 'installments'])
            ->where('user_id', $user->id)
            ->get();

        $details = [];

        DB::transaction(function () use ($credits, &$details) {
            foreach ($credits as $credit) {
                if ($credit->is_manual_schedule) {
                    continue;
                }
                if ($credit->freePayments()->where('payment_type', 'refund')->exists()) {
                    continue;
                }

                if (PlannedPayment::whereIn('credit_installment_id', $credit->installments()->select('id'))->exists()) {
                    continue;
                }

                $account = $credit->account;
                if (! $account || ! $account->hasCreditCycle()) {
                    continue;
                }

                $due = $account->firstDueDateFor(Carbon::parse($credit->purchase_date));
                if (! $due) {
                    continue;
                }

                $firstMonth = $due->copy()->startOfMonth();
                $dueDay = (int) $due->day;

                $alreadyMatches = $credit->first_due_month
                    && $credit->first_due_month->toDateString() === $firstMonth->toDateString()
                    && (int) $credit->due_day === $dueDay;

                if ($alreadyMatches) {
                    continue;
                }

                $from = ($credit->first_due_month ? $credit->first_due_month->format('Y-m') : 'sin fecha')
                    .($credit->due_day ? ' (día '.(int) $credit->due_day.')' : '');

                $credit->update([
                    'first_due_month' => $firstMonth->toDateString(),
                    'due_day' => $dueDay,
                ]);

                // Solo recorre las FECHAS de las mensualidades; no cambia montos ni pagos.
                foreach ($credit->installments()->orderBy('installment_number')->get() as $installment) {
                    $period = $firstMonth->copy()->addMonths($installment->installment_number - 1);

                    $installment->update([
                        'period_month' => $period->toDateString(),
                        'due_date' => $period->copy()->day(min($dueDay, $period->daysInMonth))->toDateString(),
                    ]);
                }

                $details[] = [
                    'name' => $credit->name,
                    'card' => $account->name,
                    'from' => $from,
                    'to' => $firstMonth->format('Y-m').' (día '.$dueDay.')',
                ];
            }
        });

        $updated = count($details);

        return back()
            ->with(
                'success',
                $updated > 0
                    ? "Se recalcularon las fechas de pago de {$updated} crédito(s) según el ciclo de su tarjeta."
                    : 'No hubo créditos por recalcular (revisa que las tarjetas tengan día de corte y de pago configurados).'
            )
            ->with('recalculated', $details);
    }

    public function destroy(Request $request, CreditPurchase $credit)
    {
        abort_unless($credit->user_id === $request->user()->id, 403);
        $this->guardRefundedCredit($credit);

        $snapshot = DB::transaction(function () use ($request, $credit) {
            $snapshot = $this->deleteSnapshots->captureBeforeDelete($request->user(), $credit, 'credit_purchase');

            $credit->delete();

            return $snapshot;
        });

        return back()
            ->with('success', 'Crédito eliminado.')
            ->with('undo_delete', [
                'token' => $snapshot->token,
                'label' => 'Deshacer',
                'expires_at' => $snapshot->expires_at,
            ]);
    }

    public function markInstallmentPaid(Request $request, CreditInstallment $installment)
    {
        abort_unless($installment->user_id === $request->user()->id, 403);

        if ($installment->status === 'paid') {
            return back()->with('error', 'Esta mensualidad ya estaba pagada.');
        }

        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'payment_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $request->user()->id))],
        ]);

        $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();
        DB::transaction(function () use ($installment, $paidOn, $data) {
            $installment = CreditInstallment::whereKey($installment->id)->lockForUpdate()->firstOrFail();
            if ($installment->status === 'paid') {
                throw ValidationException::withMessages(['paid_on' => 'Esta mensualidad ya estaba pagada.']);
            }

            $this->payInstallment($installment, $paidOn, $data['payment_account_id'] ?? null);
            $credit = $installment->creditPurchase;
            $this->schedule->flush($credit->id);
            $this->refreshCreditStatus($credit);
        });

        return back()->with('success', 'Mensualidad marcada como pagada.');
    }

    public function syncPlannedSeries(Request $request, CreditPurchase $credit)
    {
        abort_unless($credit->user_id === $request->user()->id, 403);

        $template = PlannedPayment::where('user_id', $credit->user_id)
            ->whereIn('credit_installment_id', $credit->installments()->select('id'))
            ->orderBy('period_month')
            ->first();

        if (! $template) {
            return back()->with('warning', 'Primero vincula una mensualidad con su pago planeado.');
        }

        $count = $this->plannedSeries->linkFuture($template);

        return back()->with('success', $count
            ? "Se unificaron {$count} pagos futuros con sus mensualidades."
            : 'Los pagos futuros de este crédito ya están unificados o no tienen una coincidencia única.');
    }

    public function updatePaymentPlan(Request $request, CreditPurchase $credit)
    {
        abort_unless($credit->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'planned_payment_day' => ['nullable', 'integer', 'min:1', 'max:31'],
        ]);

        $credit->update(['planned_payment_day' => $data['planned_payment_day'] ?? null]);

        return back()->with('success', $credit->planned_payment_day
            ? "El día {$credit->planned_payment_day} quedó como fecha prevista para todas las mensualidades pendientes de {$credit->name}. El pago se registra en Créditos."
            : "Se quitó el día previsto recurrente de {$credit->name}. Se conservan las fechas de pagos planeados antiguos que ya estaban vinculados; las demás cuotas usan su vencimiento. El pago se registra en Créditos.");
    }

    /**
     * Pago masivo por acreedor: salda TODAS las mensualidades del mes en curso de
     * un acreedor (cuenta/tarjeta) de un clic. Hace lo mismo que el check verde
     * por cada mensualidad: crea el movimiento (egreso ligado a la cuenta del
     * crédito) y la marca pagada. Todo en una transacción.
     */
    public function payCreditorMonth(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'creditor_name' => ['nullable', 'string', 'max:255'],
            'paid_on' => ['nullable', 'date'],
            'payment_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
        ]);

        $accountId = $data['account_id'] ?? null;
        $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();
        $currentMonth = now()->startOfMonth();

        $credits = CreditPurchase::with('installments')
            ->where('user_id', $user->id)
            ->where('status', '!=', 'paid')
            ->when($accountId !== null, fn ($query) => $query->where('account_id', $accountId))
            ->when($accountId === null, fn ($query) => $query->whereNull('account_id'))
            ->get();

        $paidCount = 0;
        $paidTotal = 0.0;

        DB::transaction(function () use ($credits, $currentMonth, $paidOn, $data, &$paidCount, &$paidTotal) {
            foreach ($credits as $credit) {
                $touched = false;
                $this->schedule->flush($credit->id);

                foreach ($credit->installments as $installment) {
                    if ($installment->status === 'paid'
                        || ! $installment->period_month
                        || ! $installment->period_month->isSameMonth($currentMonth)) {
                        continue;
                    }

                    $remaining = $this->effectiveRemaining($credit, $installment);

                    if ($remaining <= 0) {
                        continue;
                    }

                    $remaining = $this->payInstallment($installment, $paidOn, $data['payment_account_id'] ?? null);
                    if ($remaining <= 0) {
                        continue;
                    }

                    $paidCount++;
                    $paidTotal = round($paidTotal + $remaining, 2);
                    $touched = true;
                }

                if ($touched) {
                    $this->schedule->flush($credit->id);
                    $this->refreshCreditStatus($credit);
                }
            }
        });

        $label = $data['creditor_name'] ?? 'el acreedor';

        if ($paidCount === 0) {
            return back()->with('warning', 'No había mensualidades de '.$label.' por pagar en este mes.');
        }

        return back()->with(
            'success',
            'Se pagaron '.$paidCount.' mensualidad(es) de '.$label.' de este mes por $'.number_format($paidTotal, 2).'.'
        );
    }

    /**
     * Pago por selección manual: paga exactamente las mensualidades marcadas por
     * el usuario, incluidas cuotas adelantadas (típicamente del mismo acreedor). El total
     * es la suma de las seleccionadas. Cada una se marca pagada y crea su
     * movimiento, igual que el check verde. Todo en una transacción.
     */
    public function payInstallmentsSelection(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'installment_ids' => ['required', 'array', 'min:1'],
            'installment_ids.*' => ['integer'],
            'paid_on' => ['nullable', 'date'],
            'payment_account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
        ]);

        $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();

        $installments = CreditInstallment::with('creditPurchase')
            ->where('user_id', $user->id)
            ->whereIn('id', $data['installment_ids'])
            ->get();

        $paidCount = 0;
        $paidTotal = 0.0;

        DB::transaction(function () use ($installments, $paidOn, $data, &$paidCount, &$paidTotal) {
            $affected = [];

            foreach ($installments as $installment) {
                $credit = $installment->creditPurchase;

                if ($installment->status === 'paid' || ! $credit) {
                    continue;
                }

                $remaining = $this->effectiveRemaining($credit, $installment);

                if ($remaining <= 0) {
                    continue;
                }

                $remaining = $this->payInstallment($installment, $paidOn, $data['payment_account_id'] ?? null);
                if ($remaining <= 0) {
                    continue;
                }

                $paidCount++;
                $paidTotal = round($paidTotal + $remaining, 2);
                $affected[$credit->id] = $credit;
            }

            foreach ($affected as $credit) {
                $this->schedule->flush($credit->id);
                $this->refreshCreditStatus($credit);
            }
        });

        if ($paidCount === 0) {
            return back()->with('warning', 'No se pagó ninguna mensualidad (ya estaban pagadas).');
        }

        return back()->with('success', 'Se pagaron '.$paidCount.' mensualidad(es) por $'.number_format($paidTotal, 2).'.');
    }

    public function markInstallmentRegistered(Request $request, CreditInstallment $installment)
    {
        abort_unless($installment->user_id === $request->user()->id, 403);

        if (PlannedPayment::where('credit_installment_id', $installment->id)->exists()) {
            return back()->with('error', 'Esta mensualidad ya está vinculada con un pago planeado.');
        }

        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
        ]);

        $paidOn = isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today();
        DB::transaction(function () use ($installment, $paidOn) {
            $credit = CreditPurchase::whereKey($installment->credit_purchase_id)->lockForUpdate()->firstOrFail();
            $installment = CreditInstallment::whereKey($installment->id)->lockForUpdate()->firstOrFail();
            if ($installment->status === 'paid') {
                return;
            }
            if (PlannedPayment::where('credit_installment_id', $installment->id)->exists()) {
                throw ValidationException::withMessages(['paid_on' => 'Esta mensualidad ya está vinculada con un pago planeado.']);
            }
            $this->schedule->flush($credit->id);
            $installment->update([
                'status' => 'paid',
                'paid_amount' => $this->settledPaidAmount($installment, $this->effectiveRemaining($credit, $installment)),
                'paid_on' => $paidOn->toDateString(),
            ]);
            $this->schedule->flush($credit->id);
            $this->refreshCreditStatus($credit);
        }, 3);

        return back()->with('success', 'Mensualidad marcada como ya registrada.');
    }

    public function updateInstallment(Request $request, CreditInstallment $installment)
    {
        abort_unless($installment->user_id === $request->user()->id, 403);

        if (PlannedPayment::where('credit_installment_id', $installment->id)->exists()) {
            return back()->with('error', 'Desvincula primero el pago planeado de esta mensualidad.');
        }

        $data = $request->validate([
            'period_month' => ['required', 'date_format:Y-m'],
            'due_date' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'status' => ['required', Rule::in($installment->status === 'overdue' ? ['pending', 'paid', 'overdue'] : ['pending', 'paid'])],
            'paid_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($installment, $data) {
            $credit = CreditPurchase::whereKey($installment->credit_purchase_id)->lockForUpdate()->firstOrFail();
            $installment = CreditInstallment::whereKey($installment->id)->lockForUpdate()->firstOrFail();
            if (PlannedPayment::where('credit_installment_id', $installment->id)->exists()) {
                throw ValidationException::withMessages(['amount' => 'Desvincula primero el pago planeado de esta mensualidad.']);
            }

            $amount = round((float) $data['amount'], 2);
            $period = FinanceMonth::parse($data['period_month'])->toDateString();
            $dueDate = ! empty($data['due_date']) ? Carbon::parse($data['due_date'])->toDateString() : null;
            $calendarChanged = $installment->period_month?->toDateString() !== $period
                || $installment->due_date?->toDateString() !== $dueDate
                || abs((float) $installment->amount - $amount) >= 0.005;
            $statusChanged = $installment->status !== $data['status'];
            $isPaid = $data['status'] === 'paid';
            if ($calendarChanged || ($statusChanged && ! $isPaid)) {
                $this->guardRefundedCredit($credit);
            }
            $this->schedule->flush($credit->id);
            $credit->load(['installments', 'freePayments']);
            $allocationBefore = $this->schedule->allocationFor($credit);
            $freeApplied = $allocationBefore[$installment->id] ?? 0.0;

            // Changing a date or contractual amount is not a new cash payment.
            // Keep existing partial payments and their movements unless the
            // user explicitly changes the payment status.
            $paidAmount = $statusChanged
                ? ($isPaid ? round(max(0, $amount - $freeApplied), 2) : 0)
                : (float) $installment->paid_amount;
            if ($amount + 0.004 < $paidAmount + $freeApplied) {
                throw ValidationException::withMessages([
                    'amount' => 'El importe no puede quedar por debajo del dinero y los abonos ya aplicados. Revisa primero los pagos.',
                ]);
            }
            $status = $isPaid && $paidAmount + $freeApplied + 0.004 < $amount ? 'pending' : $data['status'];

            if ($statusChanged && ! $isPaid && $installment->movement_id) {
                $movement = Movement::where('user_id', $installment->user_id)
                    ->whereKey($installment->movement_id)
                    ->lockForUpdate()
                    ->first();

                if ($movement?->source === 'credit_installment') {
                    $movement->delete();
                }
            }

            $installment->update([
                'period_month' => $period,
                'due_date' => $dueDate,
                'amount' => $amount,
                'status' => $status,
                'paid_amount' => $paidAmount,
                'paid_on' => $statusChanged
                    ? ($isPaid ? ($data['paid_on'] ?? today()->toDateString()) : null)
                    : ($data['paid_on'] ?? $installment->paid_on),
                'movement_id' => $statusChanged && ! $isPaid ? null : $installment->movement_id,
                'notes' => $data['notes'] ?? null,
            ]);

            if ($calendarChanged) {
                $credit->update(['is_manual_schedule' => true, 'due_day' => null]);
                $this->renumberInstallments($credit);
                $credit->unsetRelation('installments');
                $this->schedule->flush($credit->id);
                if ($this->schedule->allocationFor($credit) != $allocationBefore) {
                    throw ValidationException::withMessages([
                        'period_month' => 'Este cambio movería abonos libres a otra mensualidad. Revisa sus abonos antes de cambiar el calendario.',
                    ]);
                }
            }

            $this->schedule->flush($credit->id);
            $this->refreshCreditFromInstallments($credit);
        }, 3);

        return back()->with('success', 'Mensualidad actualizada.');
    }

    public function storeFreePayment(Request $request, CreditPurchase $credit)
    {
        abort_unless($credit->user_id === $request->user()->id, 403);

        $user = $request->user();
        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'category_id' => ['nullable', 'integer', Rule::exists('finance_categories', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'movement_id' => ['nullable', 'integer', Rule::exists('finance_movements', 'id')->where(fn ($query) => $query->where('user_id', $user->id)->where('movement_type', 'expense'))],
            'notes' => ['nullable', 'string'],
        ]);

        $movement = ! empty($data['movement_id'])
            ? Movement::where('user_id', $user->id)->whereKey($data['movement_id'])->first()
            : null;

        try {
            $this->freePayments->createFreePayment(
                $credit,
                isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : today(),
                (float) $data['amount'],
                $data['account_id'] ?? null,
                $data['category_id'] ?? null,
                $data['notes'] ?? null,
                $movement,
            );
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Abono libre registrado como egreso real.');
    }

    public function destroyFreePayment(Request $request, CreditFreePayment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 403);
        if ($payment->payment_type === 'refund') {
            return back()->with('error', 'Gestiona esta aplicación desde Devoluciones de tarjeta.');
        }
        $this->guardRefundedCredit($payment->creditPurchase()->firstOrFail());

        $snapshot = DB::transaction(function () use ($request, $payment) {
            $snapshot = $this->deleteSnapshots->captureBeforeDelete($request->user(), $payment, 'credit_free_payment');

            $this->freePayments->deleteFreePayment($payment);

            return $snapshot;
        });

        return back()
            ->with('success', 'Abono libre eliminado.')
            ->with('undo_delete', [
                'token' => $snapshot->token,
                'label' => 'Deshacer',
                'expires_at' => $snapshot->expires_at,
            ]);
    }

    public function destroyInstallment(Request $request, CreditInstallment $installment)
    {
        abort_unless($installment->user_id === $request->user()->id, 403);
        $this->guardRefundedCredit($installment->creditPurchase()->firstOrFail());

        if (PlannedPayment::where('credit_installment_id', $installment->id)->exists()) {
            return back()->with('error', 'Desvincula primero el pago planeado de esta mensualidad.');
        }

        $snapshot = DB::transaction(function () use ($request, $installment) {
            $credit = $installment->creditPurchase()->firstOrFail();
            $snapshot = $this->deleteSnapshots->captureBeforeDelete($request->user(), $installment, 'credit_installment');

            $installment->delete();
            $this->renumberInstallments($credit);
            $this->refreshCreditFromInstallments($credit);

            return $snapshot;
        });

        return back()
            ->with('success', 'Mensualidad eliminada.')
            ->with('undo_delete', [
                'token' => $snapshot->token,
                'label' => 'Deshacer',
                'expires_at' => $snapshot->expires_at,
            ]);
    }

    /**
     * Si el crédito se carga a una tarjeta con ciclo configurado (día de corte
     * y de pago), calcula automáticamente el primer mes y día de pago reales a
     * partir de la fecha de compra. No cambia montos ni mensualidades.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyCardCycle($user, array $data): array
    {
        $account = ! empty($data['account_id'])
            ? Account::where('user_id', $user->id)->find($data['account_id'])
            : null;

        if ($account && $account->hasCreditCycle()) {
            $due = $account->firstDueDateFor(Carbon::parse($data['purchase_date']));

            if ($due) {
                $data['first_due_month'] = $due->format('Y-m');
                $data['due_day'] = $due->day;
            }
        }

        // Si la tarjeta tiene ciclo, el primer mes y el día de pago se calculan
        // arriba y el formulario ni siquiera los pide. Si no se capturó primer
        // mes (campo omitido), usa el mes de la compra como respaldo seguro.
        if (empty($data['first_due_month'])) {
            $data['first_due_month'] = Carbon::parse($data['purchase_date'])->format('Y-m');
        }

        return $data;
    }

    private function creditData(Request $request, $user): array
    {
        return $request->validate([
            'purchase_date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:255'],
            'amount_mode' => ['nullable', Rule::in(['total', 'monthly'])],
            'total_amount' => ['nullable', 'numeric', 'min:0.01'],
            'monthly_amount' => ['nullable', 'numeric', 'min:0.01'],
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'first_due_month' => ['nullable', 'date_format:Y-m'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'planned_payment_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'account_id' => ['nullable', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'category_id' => ['nullable', 'integer', Rule::exists('finance_categories', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'notes' => ['nullable', 'string'],
        ]);
    }

    private function manualCreditMetadataData(Request $request, $user): array
    {
        return $request->validate([
            'purchase_date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:255'],
            'account_id' => ['required', 'integer', Rule::exists('finance_accounts', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'category_id' => ['nullable', 'integer', Rule::exists('finance_categories', 'id')->where(fn ($query) => $query->where('user_id', $user->id))],
            'notes' => ['nullable', 'string'],
        ]);
    }

    private function creditAmounts(array $data): array
    {
        $mode = $data['amount_mode'] ?? 'total';
        $months = (int) $data['months'];

        if ($mode === 'monthly') {
            if (empty($data['monthly_amount'])) {
                throw ValidationException::withMessages([
                    'monthly_amount' => 'Captura el pago mensual del crédito.',
                ]);
            }

            $monthly = round((float) $data['monthly_amount'], 2);

            return [
                'mode' => 'monthly',
                'monthly' => $monthly,
                'total' => round($monthly * $months, 2),
            ];
        }

        if (empty($data['total_amount'])) {
            throw ValidationException::withMessages([
                'total_amount' => 'Captura el total del crédito.',
            ]);
        }

        return [
            'mode' => 'total',
            'monthly' => null,
            'total' => round((float) $data['total_amount'], 2),
        ];
    }

    private function syncInstallments(CreditPurchase $credit, float $total, int $months, Carbon $firstMonth, ?int $dueDay, ?float $monthlyAmount = null): void
    {
        $amounts = $this->installmentAmounts($total, $months, $monthlyAmount);
        $existing = $credit->installments()->get()->keyBy('installment_number');

        for ($index = 1; $index <= $months; $index++) {
            $period = $firstMonth->copy()->addMonths($index - 1);
            $dueDate = $dueDay
                ? $period->copy()->day(min((int) $dueDay, $period->daysInMonth))->toDateString()
                : null;
            $amount = $amounts[$index - 1];
            $installment = $existing->get($index);
            $paidAmount = $installment
                ? min((float) $installment->paid_amount, $amount)
                : 0;
            // Corregir el total contratado no equivale a pagar la diferencia.
            // Si una cuota pagada aumenta, conserva el dinero real registrado y
            // reábrela por el residual en vez de inflar paid_amount en silencio.
            $status = $installment?->status === 'paid' && $paidAmount + 0.004 >= $amount
                ? 'paid'
                : 'pending';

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
                    'paid_amount' => $paidAmount,
                    'paid_on' => $installment?->paid_on,
                    'status' => $status,
                    'movement_id' => $installment?->movement_id,
                    'notes' => $installment?->notes,
                ]
            );
        }

        $credit->installments()
            ->where('installment_number', '>', $months)
            ->delete();
    }

    private function installmentAmounts(float $total, int $months, ?float $monthlyAmount = null): array
    {
        if ($monthlyAmount !== null) {
            return array_fill(0, $months, round($monthlyAmount, 2));
        }

        $baseAmount = round($total / $months, 2);
        $amounts = [];
        $createdAmount = 0.0;

        for ($index = 1; $index <= $months; $index++) {
            $amount = $index === $months
                ? round($total - $createdAmount, 2)
                : $baseAmount;
            $amounts[] = $amount;
            $createdAmount += $amount;
        }

        return $amounts;
    }

    private function guardRefundedCredit(CreditPurchase $credit): void
    {
        try {
            $this->cardRefunds->assertCreditCanBeChanged($credit);
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages(['credit' => $exception->getMessage()]);
        }
    }

    private function renumberInstallments(CreditPurchase $credit): void
    {
        $credit->installments()
            ->orderBy('period_month')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->values()
            ->each(fn (CreditInstallment $installment, int $index) => $installment->update([
                'installment_number' => $index + 1,
            ]));
    }

    private function refreshCreditFromInstallments(CreditPurchase $credit): void
    {
        $installments = $credit->installments()->orderBy('installment_number')->get();

        if ($installments->isEmpty()) {
            $credit->delete();

            return;
        }

        $this->freePayments->refreshCreditFromInstallments($credit);
    }

    private function refreshCreditStatus(CreditPurchase $credit): void
    {
        $this->freePayments->syncCreditStatus($credit);
    }

    /** Registra un solo egreso y, si existe, salda el pago planeado vinculado. */
    private function payInstallment(CreditInstallment $installment, Carbon $paidOn, ?int $paymentAccountId): float
    {
        $installment = CreditInstallment::where('user_id', $installment->user_id)
            ->whereKey($installment->id)->lockForUpdate()->firstOrFail();
        if ($installment->status === 'paid') {
            return 0.0;
        }

        $credit = $installment->creditPurchase()->firstOrFail();
        $this->schedule->flush($credit->id);
        $remaining = $this->effectiveRemaining($credit, $installment);
        $planned = PlannedPayment::where('user_id', $installment->user_id)
            ->where('credit_installment_id', $installment->id)
            ->lockForUpdate()->first();

        if ($planned && (! in_array($planned->status, ['pending', 'overdue'], true)
            || $planned->movement_id || (float) $planned->paid_amount > 0
            || ! $planned->period_month?->isSameMonth($installment->period_month)
            || abs((float) $planned->amount - $remaining) >= 0.005)) {
            throw ValidationException::withMessages([
                'paid_on' => 'La mensualidad y su pago planeado ya no coinciden. Revisa el vínculo antes de pagar.',
            ]);
        }

        $movement = $remaining > 0 ? Movement::create([
            'user_id' => $installment->user_id,
            'happened_on' => $paidOn->toDateString(),
            'movement_type' => 'expense',
            'amount' => $remaining,
            'description' => 'Crédito: '.$credit->name.' '.$installment->installment_number.'/'.$credit->months,
            'account_id' => $paymentAccountId ?? $credit->account_id,
            'category_id' => $credit->category_id ?? $planned?->category_id,
            'person_id' => $planned?->person_id,
            'is_san_juan' => $planned?->is_san_juan ?? false,
            'source' => 'credit_installment',
        ]) : null;

        $installment->update([
            'status' => 'paid',
            'paid_amount' => $this->settledPaidAmount($installment, $remaining),
            'paid_on' => $paidOn->toDateString(),
            'movement_id' => $movement?->id ?? $installment->movement_id,
        ]);
        $this->schedule->flush($credit->id);

        if ($planned) {
            $planned->update([
                'status' => 'paid',
                'paid_amount' => $planned->amount,
                'paid_on' => $paidOn->toDateString(),
                'movement_id' => $movement->id,
            ]);
        }

        return $remaining;
    }

    /**
     * Lo que falta pagar EN DINERO de una mensualidad: lo contratado, menos lo
     * ya pagado, menos los abonos libres que le tocaron. Es el importe del
     * egreso que se va a generar.
     */
    private function effectiveRemaining(CreditPurchase $credit, CreditInstallment $installment): float
    {
        return $this->schedule->effectivePendingFor($credit)[$installment->id]
            ?? round(max(0, (float) $installment->amount - (float) $installment->paid_amount), 2);
    }

    /**
     * `paid_amount` guarda siempre el dinero real que salió de la cuenta por esa
     * mensualidad. El hueco que queda (`amount - paid_amount`) es exactamente la
     * parte que cubrió un abono libre; dejarlo ahí es lo que evita que el
     * reparto virtual se recorra a la mensualidad siguiente y regale un mes.
     */
    private function settledPaidAmount(CreditInstallment $installment, float $paidNow): float
    {
        return round(min(
            (float) $installment->amount,
            (float) $installment->paid_amount + $paidNow
        ), 2);
    }

    private function creditSummary($credits, $creditTotals, Carbon $currentMonth, Carbon $nextMonth): array
    {
        $installments = $credits->flatMap->installments;
        $freePayments = $credits->flatMap->freePayments->where('payment_type', '!=', 'refund');
        $creditIds = $credits->pluck('id');
        $filteredTotals = $creditTotals->only($creditIds->all());

        return [
            'total' => round($credits->sum(fn (CreditPurchase $credit) => (float) $credit->total_amount), 2),
            'paid' => round($filteredTotals->sum('total_paid'), 2),
            'installment_paid' => round($installments->sum(fn (CreditInstallment $installment) => (float) $installment->paid_amount), 2),
            'free_paid' => round($freePayments->sum(fn (CreditFreePayment $payment) => (float) $payment->amount_applied), 2),
            'paid_this_month' => round(
                $installments
                    ->filter(fn (CreditInstallment $installment) => $installment->paid_on?->isSameMonth($currentMonth))
                    ->sum(fn (CreditInstallment $installment) => (float) $installment->paid_amount)
                + $freePayments
                    ->filter(fn (CreditFreePayment $payment) => $payment->paid_on?->isSameMonth($currentMonth))
                    ->sum(fn (CreditFreePayment $payment) => (float) $payment->amount_applied),
                2
            ),
            'pending' => round($filteredTotals->sum('balance_due'), 2),
            'current_month' => round($credits->sum(fn (CreditPurchase $credit) => $this->schedule->effectiveTotalForMonth($credit, $currentMonth)), 2),
            'next_month' => round($credits->sum(fn (CreditPurchase $credit) => $this->schedule->effectiveTotalForMonth($credit, $nextMonth)), 2),
            'active_count' => $credits->where('status', '!=', 'paid')->count(),
        ];
    }

    private function isOnixCredit(CreditPurchase $credit): bool
    {
        return str($credit->name)->ascii()->lower()->contains('onix')
            || str($credit->account?->name ?? '')->ascii()->lower()->contains('onix');
    }

    private function creditorSummaries($credits, $creditTotals, Carbon $currentMonth, Carbon $nextMonth)
    {
        return $credits
            ->groupBy(fn (CreditPurchase $credit) => $credit->account?->name ?: 'Sin acreedor')
            ->map(function ($group, string $creditorName) use ($creditTotals, $currentMonth, $nextMonth) {
                $style = $this->creditorStyle($creditorName, $group->first()?->account?->color);
                $items = $group
                    ->map(function (CreditPurchase $credit) use ($creditTotals, $style, $creditorName, $currentMonth, $nextMonth) {
                        $totals = $creditTotals[$credit->id] ?? $this->freePayments->totals($credit);
                        $currentDue = $this->schedule->effectiveTotalForMonth($credit, $currentMonth);
                        $nextDue = $this->schedule->effectiveTotalForMonth($credit, $nextMonth);
                        $installmentPaidThisMonth = $credit->installments
                            ->filter(fn (CreditInstallment $installment) => $installment->paid_on?->isSameMonth($currentMonth))
                            ->sum(fn (CreditInstallment $installment) => (float) $installment->paid_amount);
                        $freePaidThisMonth = $credit->freePayments
                            ->where('payment_type', '!=', 'refund')
                            ->filter(fn (CreditFreePayment $payment) => $payment->paid_on?->isSameMonth($currentMonth))
                            ->sum(fn (CreditFreePayment $payment) => (float) $payment->amount_applied);
                        $paidThisMonth = round($installmentPaidThisMonth + $freePaidThisMonth, 2);

                        return [
                            'id' => $credit->id,
                            'name' => $credit->name,
                            'notes' => $credit->notes,
                            'months' => $credit->months,
                            'status' => $credit->status,
                            'creditor' => $creditorName,
                            'style' => $style,
                            'total' => (float) $credit->total_amount,
                            'paid' => (float) ($totals['total_paid'] ?? 0),
                            'pending' => (float) ($totals['balance_due'] ?? 0),
                            'current_due' => $currentDue,
                            'paid_this_month' => $paidThisMonth,
                            'next_due' => $nextDue,
                        ];
                    })
                    ->sortByDesc('pending')
                    ->values();

                $account = $group->first()?->account;
                $lastPaid = $group->flatMap->installments
                    ->filter(fn (CreditInstallment $installment) => $installment->status === 'paid' && $installment->movement?->account_id)
                    ->sortByDesc(fn (CreditInstallment $installment) => $installment->paid_on?->timestamp ?? 0)
                    ->first();
                $creditLimit = ($account && $account->credit_limit !== null) ? (float) $account->credit_limit : null;
                $pending = round($items->sum('pending'), 2);

                // Cuotas del mes actual y del siguiente para pagar por selección
                // o adelantar un mes y liberar disponible en la tarjeta.
                $pendingInstallments = $group
                    ->flatMap(function (CreditPurchase $credit) use ($currentMonth, $nextMonth) {
                        $effective = $this->schedule->effectivePendingFor($credit);

                        return $credit->installments
                            ->filter(fn (CreditInstallment $installment) => $installment->status !== 'paid'
                                && $installment->period_month
                                && ($installment->period_month->isSameMonth($currentMonth)
                                    || $installment->period_month->isSameMonth($nextMonth))
                                && ($effective[$installment->id] ?? 0) > 0.005)
                            ->map(fn (CreditInstallment $installment) => [
                                'id' => $installment->id,
                                'credit_name' => $credit->name,
                                'installment_number' => $installment->installment_number,
                                'months' => $credit->months,
                                'amount' => round($effective[$installment->id] ?? 0, 2),
                                'due_date' => $installment->due_date?->toDateString(),
                                'period_label' => $installment->period_month?->format('Y-m'),
                            ]);
                    })
                    ->sortBy(fn (array $installment) => $installment['period_label'].'|'.($installment['due_date'] ?? '9999-99-99'))
                    ->values()
                    ->all();

                return [
                    'name' => $creditorName,
                    'key' => str('creditor-'.$creditorName)->slug()->toString() ?: 'sin-acreedor',
                    'account_id' => $account?->id,
                    'payment_account_id' => $lastPaid?->movement?->account_id ?? $account?->id,
                    'style' => $style,
                    'pending_installments' => $pendingInstallments,
                    'count' => $items->count(),
                    'pending' => $pending,
                    'paid' => round($items->sum('paid'), 2),
                    'total' => round($items->sum('total'), 2),
                    'current_due' => round($items->sum('current_due'), 2),
                    'paid_this_month' => round($items->sum('paid_this_month'), 2),
                    'next_due' => round($items->sum('next_due'), 2),
                    'credit_limit' => $creditLimit,
                    'payment_day' => $account?->payment_day,
                    'used' => $pending,
                    'available' => $creditLimit !== null ? round($creditLimit - $pending, 2) : null,
                    'credits' => $items,
                ];
            })
            ->sortByDesc('pending')
            ->values();
    }

    private function creditorStyle(string $name, ?string $color = null): array
    {
        $normalized = str($name)->ascii()->lower()->toString();

        $styles = [
            'nu' => ['label' => 'NU', 'color' => '#7c3aed', 'soft' => 'rgba(124, 58, 237, .14)', 'text' => '#c4b5fd', 'badge_text' => '#ffffff'],
            'mpw' => ['label' => 'MPW', 'color' => '#facc15', 'soft' => 'rgba(250, 204, 21, .16)', 'text' => '#fde68a', 'badge_text' => '#111827'],
            'didi' => ['label' => 'DIDI', 'color' => '#f97316', 'soft' => 'rgba(249, 115, 22, .16)', 'text' => '#fdba74', 'badge_text' => '#111827'],
            'mercado pago' => ['label' => 'Mercado Pago', 'color' => '#00b4d8', 'soft' => 'rgba(0, 180, 216, .16)', 'text' => '#67e8f9', 'badge_text' => '#111827'],
            'bbva' => ['label' => 'BBVA', 'color' => '#2563eb', 'soft' => 'rgba(37, 99, 235, .16)', 'text' => '#93c5fd', 'badge_text' => '#ffffff'],
            'amazon' => ['label' => 'Amazon', 'color' => '#f59e0b', 'soft' => 'rgba(245, 158, 11, .16)', 'text' => '#fcd34d', 'badge_text' => '#111827'],
            'sin acreedor' => ['label' => 'Sin acreedor', 'color' => '#94a3b8', 'soft' => 'rgba(148, 163, 184, .14)', 'text' => '#cbd5e1', 'badge_text' => '#111827'],
        ];

        foreach ($styles as $needle => $style) {
            if (str_contains($normalized, $needle)) {
                return $style;
            }
        }

        if ($this->isHexColor($color)) {
            return [
                'label' => $name,
                'color' => $color,
                'soft' => $this->hexToRgba($color, .16),
                'text' => $color,
                'badge_text' => $this->contrastText($color),
            ];
        }

        return ['label' => $name, 'color' => '#22c55e', 'soft' => 'rgba(34, 197, 94, .14)', 'text' => '#86efac', 'badge_text' => '#111827'];
    }

    private function isHexColor(?string $color): bool
    {
        return is_string($color) && preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1;
    }

    private function hexToRgba(string $color, float $alpha): string
    {
        [$red, $green, $blue] = sscanf($color, '#%02x%02x%02x');

        return "rgba({$red}, {$green}, {$blue}, {$alpha})";
    }

    private function contrastText(string $color): string
    {
        [$red, $green, $blue] = sscanf($color, '#%02x%02x%02x');
        $brightness = (($red * 299) + ($green * 587) + ($blue * 114)) / 1000;

        return $brightness > 150 ? '#111827' : '#ffffff';
    }
}
