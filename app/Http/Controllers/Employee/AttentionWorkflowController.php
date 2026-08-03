<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use App\Services\AttentionServiceCalculator;
use App\Services\SchedulingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttentionWorkflowController extends Controller
{
    public function __construct(
        private AttentionServiceCalculator $calculator,
        private SchedulingService $scheduling
    ) {}

    public function start(Request $request, Attention $attention): RedirectResponse
    {
        $employeeId = $request->user()->id;

        if (! $attention->services->contains('employee_id', $employeeId)) {
            abort(403);
        }

        if ($attention->status !== 'reserved') {
            abort(422, 'Solo se pueden iniciar atenciones reservadas.');
        }

        // W3: atomic start — the guarded UPDATE re-checks both the reserved
        // status and the employee scope (attention_services.employee_id), so
        // a racing cancel (or reassignment) yields 0 rows -> 409 instead of
        // resurrecting a cancelled attention as in_progress.
        $updated = DB::table('attentions')
            ->where('id', $attention->id)
            ->where('status', Attention::STATUS_RESERVED)
            ->whereExists(function ($query) use ($employeeId) {
                $query->selectRaw('1')
                    ->from('attention_services')
                    ->whereColumn('attention_services.attention_id', 'attentions.id')
                    ->where('attention_services.employee_id', $employeeId);
            })
            ->update(['status' => Attention::STATUS_IN_PROGRESS]);

        if ($updated === 0) {
            abort(409, 'La atención fue cancelada o ya no está reservada.');
        }

        if ($attention->scheduled_time && ! $attention->scheduled_end_time) {
            $this->scheduling->recalculateEndTime($attention);
        }

        return redirect()->route('employee.attentions.show', $attention);
    }

    public function close(Request $request, Attention $attention): RedirectResponse
    {
        $employeeId = $request->user()->id;

        if (! $attention->services->contains('employee_id', $employeeId)) {
            abort(403);
        }

        if ($attention->status !== 'in_progress') {
            abort(422, 'Solo se pueden cerrar atenciones en progreso.');
        }

        // Fix A belt-and-suspenders: a date-less legacy row must never become
        // payable (NULL BETWEEN would silently drop it from eligibility).
        if (is_null($attention->scheduled_date)) {
            abort(422, 'Debe establecer una fecha programada antes de cerrar la atención.');
        }

        $allErrors = [];
        foreach ($attention->services->where('employee_id', $employeeId) as $service) {
            $errors = $this->calculator->validateServiceClosing($service);
            if (! empty($errors)) {
                $allErrors[$service->id] = $errors;
            }
        }

        if (! empty($allErrors)) {
            $flatErrors = [];
            foreach ($allErrors as $serviceId => $errors) {
                foreach ($errors as $field => $messages) {
                    foreach ($messages as $message) {
                        $flatErrors["servicio_{$serviceId}_{$field}"] = $message;
                    }
                }
            }

            return back()->withErrors($flatErrors)->withInput();
        }

        // R1: the recalc re-stamps totals/commissions BEFORE the guard runs, so
        // wrap recalc + guarded UPDATE in ONE transaction — on a racing cancel
        // the guard answers 409 and the recalc's writes roll back with it
        // (no stale totals/commissions left on the cancelled row). Single-row
        // lock, short transaction — no deadlock surface.
        DB::transaction(function () use ($attention, $employeeId) {
            $this->calculator->recalculateAttentionTotals($attention);

            // W4 atomic guard: the conditional UPDATE re-checks both the status
            // AND the employee scope (attention_services.employee_id) so a
            // racing cancel or a reassignment cannot be resurrected as closed
            // by this employee.
            $updated = DB::table('attentions')
                ->where('id', $attention->id)
                ->where('status', Attention::STATUS_IN_PROGRESS)
                ->whereExists(function ($query) use ($employeeId) {
                    $query->selectRaw('1')
                        ->from('attention_services')
                        ->whereColumn('attention_services.attention_id', 'attentions.id')
                        ->where('attention_services.employee_id', $employeeId);
                })
                ->update([
                    'status' => Attention::STATUS_CLOSED,
                    'closed_at' => now(),
                ]);

            if ($updated === 0) {
                abort(409, 'La atención fue cancelada o ya no está en progreso.');
            }
        });

        return redirect()->route('employee.attentions.show', $attention);
    }
}
