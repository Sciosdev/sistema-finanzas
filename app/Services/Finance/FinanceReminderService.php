<?php

namespace App\Services\Finance;

use App\Models\Finance\Reminder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinanceReminderService
{
    public const TYPES = [
        'refrendo' => 'Refrendo',
        'verificacion' => 'Verificación',
        'recurring_payment' => 'Pago recurrente',
        'other' => 'Otro',
    ];

    public const VEHICLES = [
        'car' => 'Carro',
        'motorcycle' => 'Moto',
        'other' => 'Otro',
    ];

    public const RECURRENCES = [
        'none' => 'Una sola vez',
        'monthly' => 'Mensual',
        'quarterly' => 'Trimestral',
        'semiannual' => 'Semestral',
        'annual' => 'Anual',
    ];

    public function dashboardReminders(User $user): array
    {
        $today = now()->startOfDay();
        $upcoming = $this->upcomingForUser($user, 8);

        return [
            'upcoming' => $upcoming,
            'pending_total' => Reminder::where('user_id', $user->id)->where('status', 'pending')->count(),
            'overdue_total' => Reminder::where('user_id', $user->id)
                ->where('status', 'pending')
                ->whereDate('due_date', '<', $today->toDateString())
                ->count(),
            // El contador cubre todos los avisos, aunque la tarjeta solo muestre ocho filas.
            'soon_total' => Reminder::where('user_id', $user->id)->where('status', 'pending')
                ->whereBetween('due_date', [$today->toDateString(), $today->copy()->addDays(365)->endOfDay()->toDateTimeString()])
                ->get(['due_date', 'notify_days_before'])
                ->filter(fn (Reminder $reminder) => $this->isSoon($reminder))->count(),
        ];
    }

    public function upcomingForUser(User $user, int $limit = 25): Collection
    {
        return Reminder::query()
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->orderBy('due_date')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    public function complete(Reminder $reminder, ?Carbon $completedOn = null): ?Reminder
    {
        return $this->resolve($reminder, 'done', $completedOn);
    }

    public function skip(Reminder $reminder): ?Reminder
    {
        return $this->resolve($reminder, 'skipped');
    }

    private function resolve(Reminder $reminder, string $status, ?Carbon $completedOn = null): ?Reminder
    {
        return DB::transaction(function () use ($reminder, $status, $completedOn) {
            $current = Reminder::whereKey($reminder->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'pending') {
                return null;
            }

            $current->update([
                'status' => $status,
                'completed_on' => $status === 'done' ? ($completedOn ?? today())->toDateString() : null,
            ]);

            return $this->scheduleNext($current);
        });
    }

    private function scheduleNext(Reminder $reminder): ?Reminder
    {
        $nextDate = $this->nextDueDate($reminder);

        if (! $nextDate) {
            return null;
        }

        return Reminder::create([
            'user_id' => $reminder->user_id,
            'title' => $reminder->title,
            'reminder_type' => $reminder->reminder_type,
            'vehicle_type' => $reminder->vehicle_type,
            'due_date' => $nextDate->toDateString(),
            'amount' => $reminder->amount,
            'recurrence' => $reminder->recurrence,
            'notify_days_before' => $reminder->notify_days_before,
            'status' => 'pending',
            'notes' => $reminder->notes,
        ]);
    }

    public function nextDueDate(Reminder $reminder): ?Carbon
    {
        $date = $reminder->due_date?->copy();

        if (! $date || $reminder->recurrence === 'none') {
            return null;
        }

        return match ($reminder->recurrence) {
            'monthly' => $date->addMonthNoOverflow(),
            'quarterly' => $date->addMonthsNoOverflow(3),
            'semiannual' => $date->addMonthsNoOverflow(6),
            'annual' => $date->addYearNoOverflow(),
            default => null,
        };
    }

    public function isSoon(Reminder $reminder): bool
    {
        $today = now()->startOfDay();
        $dueDate = $reminder->due_date?->copy()->startOfDay();

        if (! $dueDate) {
            return false;
        }

        return $dueDate->gte($today)
            && $today->diffInDays($dueDate, false) <= $reminder->notify_days_before;
    }
}
