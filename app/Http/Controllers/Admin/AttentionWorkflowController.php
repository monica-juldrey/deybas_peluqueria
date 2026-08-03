<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use App\Services\AttentionServiceCalculator;
use Illuminate\Http\RedirectResponse;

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

        $attention->update(['status' => 'in_progress']);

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

        $this->calculator->recalculateAttentionTotals($attention);

        $attention->update([
            'status' => 'closed',
            'closed_at' => now(),
        ]);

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

        $totalPaid = $attention->payments->sum('amount');

        if (abs($totalPaid - $attention->final_total) > 0.01) {
            return back()->withErrors([
                'payment' => "El total pagado ($$totalPaid) no coincide con el total de la atención ($$attention->final_total).",
            ]);
        }

        $attention->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        return redirect()->route('admin.attentions.show', $attention);
    }
}
