<?php

namespace App\Services;

use App\Models\Attention;
use App\Models\AttentionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Monthly billing figures per service.
 *
 * One source of truth for both the on-screen report and the xlsx download — if
 * the export built its own query, the spreadsheet an accountant files could
 * silently disagree with the screen the admin approved it from.
 *
 * The period is pinned to `scheduled_date`, exactly like the payroll eligibility
 * predicate, so a service always falls in the same month in both places.
 * `closed_at` would put a late-closed appointment in a different month than the
 * quincena that paid it.
 */
class BillingReport
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(int $year, int $month, ?int $employeeId = null): Collection
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return AttentionService::query()
            ->with(['attention.client', 'service', 'employee', 'additives', 'discounts', 'employeePayment'])
            // Cancelled attentions are excluded by the status set, never counted.
            ->whereHas('attention', function ($query) use ($start, $end) {
                $query->whereIn('status', [Attention::STATUS_CLOSED, Attention::STATUS_PAID])
                    ->whereNotNull('scheduled_date')
                    ->whereDate('scheduled_date', '>=', $start->format('Y-m-d'))
                    ->whereDate('scheduled_date', '<=', $end->format('Y-m-d'));
            })
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->get()
            ->sortBy([
                fn (AttentionService $as) => (string) $as->employee?->name,
                fn (AttentionService $as) => (string) $as->attention->scheduled_date?->format('Y-m-d'),
                fn (AttentionService $as) => $as->id,
            ])
            ->map(fn (AttentionService $as) => [
                'id' => $as->id,
                'employee' => $as->employee?->name ?? '—',
                'employee_id' => $as->employee_id,
                'date' => $as->attention->scheduled_date?->format('Y-m-d'),
                'client' => $as->attention->client?->name ?? '—',
                'service' => $as->service?->name ?? '—',
                'final_price' => (float) $as->final_price,
                'additives' => $as->total_additives,
                'discounts' => $as->total_discounts,
                // Same basis the quincena uses, so the two reconcile.
                'invoiced' => $as->subtotal,
                'commission_rate' => (float) $as->commission_rate,
                'commission' => (float) $as->commission_amount,
                'settled' => $as->employee_payment_id !== null,
            ])
            ->values();
    }

    /**
     * Per-employee subtotals plus the grand total.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{per_employee: array<int, array<string, mixed>>, totals: array<string, mixed>}
     */
    public function summary(Collection $rows): array
    {
        $perEmployee = $rows
            ->groupBy('employee')
            ->map(fn (Collection $group, string $employee) => [
                'employee' => $employee,
                'count' => $group->count(),
                'invoiced' => round($group->sum('invoiced'), 2),
                'commission' => round($group->sum('commission'), 2),
            ])
            ->sortBy('employee')
            ->values()
            ->all();

        return [
            'per_employee' => $perEmployee,
            'totals' => [
                'count' => $rows->count(),
                'invoiced' => round($rows->sum('invoiced'), 2),
                'commission' => round($rows->sum('commission'), 2),
            ],
        ];
    }
}
