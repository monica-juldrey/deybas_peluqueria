<?php

namespace App\Services;

use App\Models\Attention;
use App\Models\AttentionService;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayment;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quincena settlement: pay an employee a percentage of what they invoiced over a
 * date range, minus whatever they still owe.
 *
 * Two invariants shape everything here:
 *
 *  1. A service is paid EXACTLY ONCE. The proof is the `employee_payment_id`
 *     stamp: the eligible set excludes stamped rows, and the stamping UPDATE is
 *     guarded so a row that got stamped between deriving and writing aborts the
 *     whole settlement instead of paying twice.
 *  2. The per-service `commission_amount` is NEVER rewritten. It is the source of
 *     truth for what a service earned; a settlement is a separate layer on top,
 *     with its own percentage snapshot.
 */
class PayrollService
{
    /**
     * THE eligibility predicate. Both the preview and the settlement call this,
     * so the admin can never confirm a set the server would compute differently.
     *
     * Eligible means: this employee's service, on an attention that is closed or
     * paid (so cancelled is excluded by the status set), not already stamped, and
     * whose scheduled_date falls inside the period — inclusive on both ends.
     *
     * scheduled_date is the ONLY date source: scheduled_end_time is a TIME column
     * with no date. A service scheduled in one period but closed in another
     * therefore belongs to the period containing its scheduled_date.
     */
    public function eligibleServices(int $employeeId, string $from, string $to): Collection
    {
        return AttentionService::query()
            ->with(['attention.client', 'service', 'additives', 'discounts'])
            ->where('employee_id', $employeeId)
            ->whereNull('employee_payment_id')
            ->whereHas('attention', function ($query) use ($from, $to) {
                $query->whereIn('status', [Attention::STATUS_CLOSED, Attention::STATUS_PAID])
                    // NULL BETWEEN is false in MySQL, so a date-less row would be
                    // silently dropped. It cannot happen for new data (the model
                    // rejects closing without a date) but the filter is explicit
                    // so the intent is not mistaken for an accident.
                    ->whereNotNull('scheduled_date')
                    ->whereDate('scheduled_date', '>=', $from)
                    ->whereDate('scheduled_date', '<=', $to);
            })
            ->get()
            ->sortBy([
                fn (AttentionService $as) => (string) $as->attention->scheduled_date?->format('Y-m-d'),
                fn (AttentionService $as) => $as->id,
            ])
            ->values();
    }

    /**
     * What the salon invoiced for these services: the subtotal, so additives the
     * employee actually performed count and discounts granted come off. Using the
     * bare final_price would commission work that was never charged.
     */
    public function totalInvoiced(Collection $services): float
    {
        return round($services->sum(fn (AttentionService $as) => $as->subtotal), 2);
    }

    public function commission(float $totalInvoiced, float $percentage): float
    {
        return round($totalInvoiced * $percentage / 100, 2);
    }

    /**
     * Net is floored at zero: a deduction larger than the commission never turns
     * into a payment the employee owes back. The excess simply stays as debt.
     */
    public function net(float $commission, float $deduction): float
    {
        return round(max(0, $commission - $deduction), 2);
    }

    /**
     * The most that may be deducted in this run: never more than is owed, never
     * more than the commission being paid.
     */
    public function maxDeduction(float $commission, float $outstandingDebt): float
    {
        return round(min($commission, $outstandingDebt), 2);
    }

    /**
     * Spread a single typed amount across the open loans, oldest first.
     *
     * Pure and separate from the transaction so the allocation arithmetic is
     * testable on its own. Returns [loanId => amount], skipping zero allocations.
     *
     * @param  Collection<int, EmployeeLoan>  $loans  ordered oldest first
     * @return array<int, float>
     */
    public function allocateDeduction(Collection $loans, float $amount): array
    {
        $remaining = round($amount, 2);
        $allocations = [];

        foreach ($loans as $loan) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($loan->balance, $remaining);

            if ($take <= 0) {
                continue;
            }

            $allocations[$loan->id] = round($take, 2);
            $remaining = round($remaining - $take, 2);
        }

        return $allocations;
    }

    /**
     * Persist a settlement.
     *
     * The ordering below is deliberate and must not be rearranged:
     *
     *  1. Re-derive the eligible set server-side. The client's view may be stale;
     *     what the server derives now is what gets paid. An empty set is a 422 and
     *     creates NOTHING — otherwise a double-click would leave a zero-total row
     *     permanently occupying the UNIQUE(employee, period) key.
     *  2. Lock the employee's open loans BEFORE validating the deduction cap. The
     *     other order lets two concurrent settlements each validate against a
     *     stale balance, both pass, and over-deduct into a negative balance.
     *  3. Create the payment row before stamping, so the FK target exists.
     *  4. Stamp each service with a guarded UPDATE that re-checks both the stamp
     *     and the attention status. Zero affected rows means someone else got
     *     there first, or the attention was cancelled mid-settlement: roll back
     *     and report a conflict rather than paying twice.
     *
     * @throws HttpResponseException via abort()
     */
    public function settle(
        int $employeeId,
        string $from,
        string $to,
        float $percentage,
        float $requestedDeduction,
        ?string $paidAt,
        ?string $notes,
        int $createdBy
    ): EmployeePayment {
        try {
            return DB::transaction(function () use (
                $employeeId, $from, $to, $percentage, $requestedDeduction, $paidAt, $notes, $createdBy
            ) {
                $services = $this->eligibleServices($employeeId, $from, $to);

                if ($services->isEmpty()) {
                    abort(422, 'No hay servicios liquidables en el periodo seleccionado.');
                }

                $totalInvoiced = $this->totalInvoiced($services);
                $commission = $this->commission($totalInvoiced, $percentage);

                // Lock first, then read balances, then cap.
                $loans = EmployeeLoan::query()
                    ->where('employee_id', $employeeId)
                    ->orderBy('loan_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $outstanding = round($loans->sum(fn (EmployeeLoan $loan) => $loan->balance), 2);
                $cap = $this->maxDeduction($commission, $outstanding);
                $deduction = round(min($requestedDeduction, $cap), 2);

                if ($requestedDeduction > $cap + 0.001) {
                    abort(422, 'El descuento no puede exceder '.number_format($cap, 2).
                        ' (deuda pendiente '.number_format($outstanding, 2).
                        ', comisión '.number_format($commission, 2).').');
                }

                $payment = EmployeePayment::create([
                    'employee_id' => $employeeId,
                    'date_from' => $from,
                    'date_to' => $to,
                    'total_invoiced' => $totalInvoiced,
                    'percentage' => $percentage,
                    'commission_amount' => $commission,
                    'loan_deduction' => $deduction,
                    'net_paid' => $this->net($commission, $deduction),
                    'paid_at' => $paidAt ?: now(),
                    'notes' => $notes,
                    'created_by' => $createdBy,
                ]);

                if ($deduction > 0) {
                    $outstandingLoans = $loans->filter(fn (EmployeeLoan $loan) => $loan->balance > 0)->values();

                    foreach ($this->allocateDeduction($outstandingLoans, $deduction) as $loanId => $amount) {
                        $payment->loanAllocations()->create([
                            'employee_loan_id' => $loanId,
                            'amount' => $amount,
                        ]);
                    }
                }

                foreach ($services as $service) {
                    $stamped = DB::table('attention_services')
                        ->where('id', $service->id)
                        ->whereNull('employee_payment_id')
                        ->whereExists(function ($query) {
                            $query->select(DB::raw(1))
                                ->from('attentions')
                                ->whereColumn('attentions.id', 'attention_services.attention_id')
                                ->whereIn('attentions.status', [
                                    Attention::STATUS_CLOSED,
                                    Attention::STATUS_PAID,
                                ]);
                        })
                        ->update(['employee_payment_id' => $payment->id]);

                    if ($stamped === 0) {
                        abort(409, 'La liquidación cambió mientras se procesaba. Vuelva a cargar el periodo.');
                    }
                }

                return $payment;
            });
        } catch (QueryException $e) {
            // Match on the DRIVER error code, not the SQLSTATE: 40001 and HY000
            // are surfaces, and HY000 also covers real server failures (1040 too
            // many connections, 2006 gone away) that must NOT be softened into a
            // friendly conflict.
            $driverCode = $e->errorInfo[1] ?? null;

            // 1062 duplicate key   → the UNIQUE(employee, period) guard fired
            // 1213 deadlock        → contention with a concurrent cancel
            // 1205 lock wait timeout → contention on the loan rows
            if (in_array($driverCode, [1062, 1213, 1205], true)) {
                abort(409, 'Ya existe una liquidación para este empleado y periodo, o hubo un conflicto de concurrencia. Vuelva a cargar el periodo.');
            }

            throw $e;
        }
    }
}
