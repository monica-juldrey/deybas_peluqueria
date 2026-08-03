<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use App\Services\AttentionServiceCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class AttentionWorkflowController extends Controller
{
    public function __construct(
        private AttentionServiceCalculator $calculator
    ) {}

    public function start(Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'reserved') {
            abort(422, 'Solo se pueden iniciar atenciones reservadas.');
        }

        // W3: atomic start — the guarded UPDATE only flips a row that is
        // still 'reserved'; a racing cancel yields 0 rows -> 409 instead of
        // resurrecting a cancelled attention as in_progress.
        $updated = DB::table('attentions')
            ->where('id', $attention->id)
            ->where('status', Attention::STATUS_RESERVED)
            ->update(['status' => Attention::STATUS_IN_PROGRESS]);

        if ($updated === 0) {
            abort(409, 'La atención fue cancelada o ya no está reservada.');
        }

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function close(Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'in_progress') {
            abort(422, 'Solo se pueden cerrar atenciones en progreso.');
        }

        // Fix A belt-and-suspenders: a date-less legacy row must never become
        // payable (NULL BETWEEN would silently drop it from eligibility).
        if (is_null($attention->scheduled_date)) {
            abort(422, 'Debe establecer una fecha programada antes de cerrar la atención.');
        }

        $allErrors = [];
        foreach ($attention->services as $service) {
            $errors = $this->calculator->validateServiceClosing($service);
            if (! empty($errors)) {
                $allErrors[$service->id] = $errors;
            }
        }

        if (! empty($allErrors)) {
            return back()->withErrors($allErrors);
        }

        // R1: the recalc re-stamps totals/commissions BEFORE the guard runs, so
        // wrap recalc + guarded UPDATE in ONE transaction — on a racing cancel
        // the guard answers 409 and the recalc's writes roll back with it
        // (no stale totals/commissions left on the cancelled row). Single-row
        // lock, short transaction — no deadlock surface.
        DB::transaction(function () use ($attention) {
            $this->calculator->recalculateAttentionTotals($attention);

            // W4 atomic guard: a racing cancel (or any concurrent transition)
            // makes the conditional UPDATE affect 0 rows — answer 409 instead
            // of resurrecting a cancelled attention as closed.
            $updated = DB::table('attentions')
                ->where('id', $attention->id)
                ->where('status', Attention::STATUS_IN_PROGRESS)
                ->update([
                    'status' => Attention::STATUS_CLOSED,
                    'closed_at' => now(),
                ]);

            if ($updated === 0) {
                abort(409, 'La atención fue cancelada o ya no está en progreso.');
            }
        });

        return redirect()->route('admin.attentions.show', $attention);
    }

    public function markPaid(Attention $attention): RedirectResponse
    {
        if ($attention->status !== 'closed') {
            abort(422, 'La atención debe estar cerrada para marcar como pagada.');
        }

        // Fix A belt-and-suspenders: same date invariant as close().
        if (is_null($attention->scheduled_date)) {
            abort(422, 'Debe establecer una fecha programada antes de cerrar la atención.');
        }

        // W4: the guarded status UPDATE (attentions lock, matching the W1 lock
        // order) and the make-up payment for a positive difference run in ONE
        // transaction — a racing cancel makes the UPDATE affect 0 rows -> 409,
        // and the payment write rolls back with it. The conditional UPDATE
        // only flips a row that is still 'closed'; anything else (cancelled,
        // already paid) yields 0 rows -> 409.
        DB::transaction(function () use ($attention) {
            $totalPaid = (float) $attention->payments()->sum('amount');
            $difference = round((float) $attention->final_total - $totalPaid, 2);

            // Overpaid: no make-up concept — keep rejecting like before
            // (the abort rolls the transaction back, nothing is written).
            if ($difference < -0.01) {
                abort(422, "El total pagado (\$$totalPaid) no coincide con el total de la atención (\$$attention->final_total).");
            }

            $updated = DB::table('attentions')
                ->where('id', $attention->id)
                ->where('status', Attention::STATUS_CLOSED)
                ->update([
                    'status' => Attention::STATUS_PAID,
                    'paid_at' => now(),
                ]);

            if ($updated === 0) {
                abort(409, 'La atención fue cancelada o ya no está cerrada.');
            }

            if ($difference > 0.01) {
                $lastPayment = $attention->payments()->latest('id')->first();

                // No registered payment to inherit the method from: stay
                // conservative and keep the row closed (the abort rolls back
                // the UPDATE above) instead of inventing a default method.
                if (! $lastPayment) {
                    abort(422, 'Registre un pago antes de marcar la atención como pagada.');
                }

                $attention->payments()->create([
                    'payment_method_id' => $lastPayment->payment_method_id,
                    'amount' => $difference,
                    'notes' => 'Diferencia completada al marcar como pagada.',
                ]);
            }
        });

        return redirect()->route('admin.attentions.show', $attention);
    }
}
