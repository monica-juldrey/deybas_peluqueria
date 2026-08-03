<?php

namespace App\Http\Controllers\Employee;

use App\Http\Controllers\Controller;
use App\Models\Attention;
use App\Services\AttentionServiceCalculator;
use App\Services\SchedulingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        $attention->update(['status' => 'in_progress']);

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

        $this->calculator->recalculateAttentionTotals($attention);

        $attention->update([
            'status' => 'closed',
            'closed_at' => now(),
        ]);

        return redirect()->route('employee.attentions.show', $attention);
    }
}
